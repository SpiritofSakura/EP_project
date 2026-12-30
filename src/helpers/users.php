<?php
declare(strict_types=1);

if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = null): int
    {
        $len = 0;
        $bytes = strlen($string);
        for ($i = 0; $i < $bytes; $i++) {
            if ((ord($string[$i]) & 0xC0) !== 0x80) {
                $len++;
            }
        }
        return $len;
    }
}

if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $string, ?string $encoding = null): string
    {
        return strtr(strtolower($string), [
            'Č' => 'č', 'Š' => 'š', 'Ž' => 'ž', 'Ć' => 'ć', 'Đ' => 'đ',
            'Ä' => 'ä', 'Ö' => 'ö', 'Ü' => 'ü',
        ]);
    }
}


require_once __DIR__ . '/auth.php';

const USER_SELECT_COLUMNS = 'id_uporabnika, id_vloge, ime, priimek, email, email_potrjen, aktiven';

/* ============================================================================
 * 1. TRANSAKCIJE, VALIDACIJA IN POMOŽNE FUNKCIJE
 * ========================================================================== */

/**
 * Izvede operacijo atomarno:
 * - če transakcija še ni odprta, uporabi beginTransaction / commit / rollBack;
 * - če je zunanja transakcija že odprta, uporabi InnoDB SAVEPOINT,
 *   da delna napaka nikoli ne pusti neusklajenega zapisa (npr. uporabnik brez naslova).
 */
function user_run_in_transaction( PDO $pdo, callable $callback ): mixed
{
    if ( ! $pdo->inTransaction() ) {
        $pdo->beginTransaction();
        try {
            $result = $callback( $pdo );
            $pdo->commit();

            return $result;
        } catch ( Throwable $e ) {
            if ( $pdo->inTransaction() ) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    $savepoint = 'sp_user_' . bin2hex( random_bytes( 6 ) );
    $pdo->exec( 'SAVEPOINT ' . $savepoint );

    try {
        $result = $callback( $pdo );
        $pdo->exec( 'RELEASE SAVEPOINT ' . $savepoint );

        return $result;
    } catch ( Throwable $e ) {
        if ( $pdo->inTransaction() ) {
            $pdo->exec( 'ROLLBACK TO SAVEPOINT ' . $savepoint );
            $pdo->exec( 'RELEASE SAVEPOINT ' . $savepoint );
        }
        throw $e;
    }
}

function user_normalize_email( string $email ): string
{
    return trim( mb_strtolower( $email, 'UTF-8' ) );
}

function user_validate_basic_fields( string $ime, string $priimek, string $email ): ?string
{
    $ime = trim( $ime );
    $priimek = trim( $priimek );
    $email = user_normalize_email( $email );

    if ( $ime === '' || mb_strlen( $ime, 'UTF-8' ) > 50 ) {
        return 'Vnesite veljavno ime (največ 50 znakov).';
    }

    if ( $priimek === '' || mb_strlen( $priimek, 'UTF-8' ) > 50 ) {
        return 'Vnesite veljaven priimek (največ 50 znakov).';
    }

    if ( $email === '' || mb_strlen( $email, 'UTF-8' ) > 255 || filter_var( $email, FILTER_VALIDATE_EMAIL ) === false ) {
        return 'Vnesite veljaven e-poštni naslov.';
    }

    return null;
}

function user_validate_password( string $password ): ?string
{
    if ( mb_strlen( $password, 'UTF-8' ) < 8 ) {
        return 'Geslo mora imeti vsaj 8 znakov.';
    }

    if ( strlen( $password ) > 72 ) {
        return 'Geslo sme imeti največ 72 bajtov.';
    }

    return null;
}

function user_email_exists( PDO $pdo, string $email, ?int $excludeUserId = null ): bool
{
    $email = user_normalize_email( $email );

    if ( $excludeUserId !== null ) {
        $stmt = $pdo->prepare(
            'SELECT 1
             FROM uporabnik
             WHERE email = :email
               AND id_uporabnika <> :exclude_id
             LIMIT 1'
        );
        $stmt->execute([
            ':email' => $email,
            ':exclude_id' => $excludeUserId,
        ]);
    } else {
        $stmt = $pdo->prepare(
            'SELECT 1
             FROM uporabnik
             WHERE email = :email
             LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
    }

    return (bool) $stmt->fetchColumn();
}

function user_postal_code_exists( PDO $pdo, string $postnaStevilka ): bool
{
    $postnaStevilka = trim( $postnaStevilka );
    if ( $postnaStevilka === '' || mb_strlen( $postnaStevilka, 'UTF-8' ) > 10 ) {
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT 1
         FROM posta
         WHERE postna_stevilka = :postna_stevilka
         LIMIT 1'
    );
    $stmt->execute([':postna_stevilka' => $postnaStevilka]);

    return (bool) $stmt->fetchColumn();
}

/**
 * Validira obvezna polja naslova stranke in obstoj poštne številke v tabeli posta.
 */
function user_validate_address( PDO $pdo, array $address ): array
{
    $ulica = trim( (string) ( $address['ulica'] ?? '' ) );
    $hisnaStevilka = trim( (string) ( $address['hisna_stevilka'] ?? '' ) );
    $postnaStevilka = trim( (string) ( $address['postna_stevilka'] ?? '' ) );

    if ( $ulica === '' || mb_strlen( $ulica, 'UTF-8' ) > 100 ) {
        return ['ok' => false, 'error' => 'Vnesite veljavno ulico (največ 100 znakov).', 'data' => null];
    }

    if ( $hisnaStevilka === '' || mb_strlen( $hisnaStevilka, 'UTF-8' ) > 15 ) {
        return ['ok' => false, 'error' => 'Vnesite veljavno hišno številko (največ 15 znakov).', 'data' => null];
    }

    if ( preg_match( '/\A[\p{L}\p{N}\/\-\s]+\z/u', $hisnaStevilka ) !== 1 ) {
        return ['ok' => false, 'error' => 'Hišna številka vsebuje nedovoljene znake.', 'data' => null];
    }

    if ( $postnaStevilka === '' || mb_strlen( $postnaStevilka, 'UTF-8' ) > 10 ) {
        return ['ok' => false, 'error' => 'Vnesite veljavno poštno številko.', 'data' => null];
    }

    if ( ! user_postal_code_exists( $pdo, $postnaStevilka ) ) {
        return ['ok' => false, 'error' => 'Izbrana poštna številka ne obstaja v šifrantu pošt.', 'data' => null];
    }

    return [
        'ok' => true,
        'error' => null,
        'data' => [
            'ulica' => $ulica,
            'hisna_stevilka' => $hisnaStevilka,
            'postna_stevilka' => $postnaStevilka,
        ],
    ];
}

function user_save_customer_address_internal( PDO $pdo, int $userId, array $validatedAddress ): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO naslov_stranke (id_uporabnika, ulica, hisna_stevilka, postna_stevilka)
         VALUES (:id_uporabnika, :ulica, :hisna_stevilka, :postna_stevilka)
         ON DUPLICATE KEY UPDATE
             ulica = VALUES(ulica),
             hisna_stevilka = VALUES(hisna_stevilka),
             postna_stevilka = VALUES(postna_stevilka)'
    );
    $stmt->execute([
        ':id_uporabnika' => $userId,
        ':ulica' => $validatedAddress['ulica'],
        ':hisna_stevilka' => $validatedAddress['hisna_stevilka'],
        ':postna_stevilka' => $validatedAddress['postna_stevilka'],
    ]);
}

/**
 * Stroga ločitev pravic osebja:
 * - Administrator (1) sme upravljati samo prodajalce (2).
 * - Prodajalec (2) sme upravljati samo stranke (3).
 * - Stranka (3) ali gost nima privilegiranih pravic.
 */
function user_assert_staff_can_manage_role( array $actor, int $targetRoleId ): ?string
{
    $actorId = (int) ( $actor['id_uporabnika'] ?? 0 );
    $actorRole = (int) ( $actor['id_vloge'] ?? 0 );
    $actorActive = (int) ( $actor['aktiven'] ?? 0 );

    if ( $actorId <= 0 || $actorActive !== 1 ) {
        return 'Za to operacijo je zahtevan aktiven račun osebja.';
    }

    if ( $actorRole === ROLE_ADMIN && $targetRoleId === ROLE_PRODAJALEC ) {
        return null;
    }

    if ( $actorRole === ROLE_PRODAJALEC && $targetRoleId === ROLE_STRANKA ) {
        return null;
    }

    return 'Nimate pravic za upravljanje uporabnikov te vloge.';
}

/* ============================================================================
 * 2. PREGLED UPORABNIKOV, NASLOVOV IN ŠIFRANTA POŠT
 * ========================================================================== */

function user_list_postal_codes( PDO $pdo ): array
{
    return $pdo->query('SELECT * FROM posta ORDER BY postna_stevilka ASC')->fetchAll(PDO::FETCH_ASSOC);
}

function user_find_by_id( PDO $pdo, int $userId ): ?array
{
    if ( $userId <= 0 ) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT ' . USER_SELECT_COLUMNS . '
         FROM uporabnik
         WHERE id_uporabnika = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    return $user ?: null;
}

function user_find_by_email( PDO $pdo, string $email ): ?array
{
    $email = user_normalize_email( $email );
    if ( $email === '' ) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT ' . USER_SELECT_COLUMNS . '
         FROM uporabnik
         WHERE email = :email
         LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    return $user ?: null;
}

function user_find_address( PDO $pdo, int $userId ): ?array
{
    if ( $userId <= 0 ) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id_uporabnika, ulica, hisna_stevilka, postna_stevilka
         FROM naslov_stranke
         WHERE id_uporabnika = :id_uporabnika
         LIMIT 1'
    );
    $stmt->execute([':id_uporabnika' => $userId]);
    $address = $stmt->fetch(PDO::FETCH_ASSOC);

    return $address ?: null;
}

function user_find_with_address( PDO $pdo, int $userId ): ?array
{
    $user = user_find_by_id( $pdo, $userId );
    if ( $user === null ) {
        return null;
    }

    $user['naslov'] = ( (int) $user['id_vloge'] === ROLE_STRANKA )
        ? user_find_address( $pdo, $userId )
        : null;

    return $user;
}

/* ============================================================================
 * 3. JAVNA REGISTRACIJA STRANKE (LOČENA OD OPERACIJ OSEBJA)
 * ========================================================================== */

function user_register_customer(
    PDO $pdo,
    string $ime,
    string $priimek,
    string $email,
    string $password,
    string $confirmPassword,
    array $address
): array {
    $ime = trim( $ime );
    $priimek = trim( $priimek );
    $email = user_normalize_email( $email );

    $fieldError = user_validate_basic_fields( $ime, $priimek, $email );
    if ( $fieldError !== null ) {
        return ['ok' => false, 'error' => $fieldError, 'id_uporabnika' => null, 'user' => null];
    }

    $passwordError = user_validate_password( $password );
    if ( $passwordError !== null ) {
        return ['ok' => false, 'error' => $passwordError, 'id_uporabnika' => null, 'user' => null];
    }

    if ( $password !== $confirmPassword ) {
        return ['ok' => false, 'error' => 'Gesli se ne ujemata.', 'id_uporabnika' => null, 'user' => null];
    }

    $addressCheck = user_validate_address( $pdo, $address );
    if ( ! $addressCheck['ok'] || $addressCheck['data'] === null ) {
        return ['ok' => false, 'error' => $addressCheck['error'], 'id_uporabnika' => null, 'user' => null];
    }

    if ( user_email_exists( $pdo, $email ) ) {
        return ['ok' => false, 'error' => 'Uporabnik s tem e-poštnim naslovom že obstaja.', 'id_uporabnika' => null, 'user' => null];
    }

    $validatedAddress = $addressCheck['data'];

    try {
        $newId = user_run_in_transaction( $pdo, function ( PDO $tx ) use ( $ime, $priimek, $email, $password, $validatedAddress ): int {
            $stmt = $tx->prepare(
                'INSERT INTO uporabnik (id_vloge, ime, priimek, email, geslo_hash, email_potrjen, aktiven)
                 VALUES (:id_vloge, :ime, :priimek, :email, :geslo_hash, 0, 1)'
            );
            $stmt->execute([
                ':id_vloge' => ROLE_STRANKA,
                ':ime' => $ime,
                ':priimek' => $priimek,
                ':email' => $email,
                ':geslo_hash' => hash_password( $password ),
            ]);

            $id = (int) $tx->lastInsertId();
            user_save_customer_address_internal( $tx, $id, $validatedAddress );

            return $id;
        } );
    } catch ( PDOException $e ) {
        if ( $e->getCode() === '23000' ) {
            return ['ok' => false, 'error' => 'Uporabnik s tem e-poštnim naslovom že obstaja ali pa naslov ni veljaven.', 'id_uporabnika' => null, 'user' => null];
        }
        throw $e;
    }

    return [
        'ok' => true,
        'error' => null,
        'id_uporabnika' => $newId,
        'user' => user_find_with_address( $pdo, $newId ),
    ];
}

/* ============================================================================
 * 4. LASTNI PROFIL IN SPREMEMBA LASTNEGA GESLA (A, B, C)
 * ========================================================================== */

// Pri urejanju profila in pri prodajalcu uporabimo isto pravilo za potrditev e-pošte.
function user_customer_email_status( PDO $pdo, int $userId, string $email ): int
{
    $stmt = $pdo->prepare( 'SELECT email, email_potrjen FROM uporabnik WHERE id_uporabnika = ? FOR UPDATE' );
    $stmt->execute( [$userId] );
    $user = $stmt->fetch( PDO::FETCH_ASSOC );
    if ( ! $user ) {
        throw new RuntimeException( 'Stranka ne obstaja več.' );
    }
    if ( user_normalize_email( $user['email'] ) === $email ) {
        return (int) $user['email_potrjen'];
    }

    // Povezave, poslane na prejšnji naslov, ne smejo potrditi novega.
    $stmt = $pdo->prepare( 'UPDATE potrditveni_zeton SET uporabljen = 1 WHERE id_uporabnika = ? AND uporabljen = 0' );
    $stmt->execute( [$userId] );
    return 0;
}

function user_update_own_profile(
    PDO $pdo,
    array $actor,
    string $ime,
    string $priimek,
    string $email,
    ?array $address = null
): array {
    $userId = (int) ( $actor['id_uporabnika'] ?? 0 );
    $existing = user_find_by_id( $pdo, $userId );
    if ( $existing === null || (int) $existing['aktiven'] !== 1 ) {
        return ['ok' => false, 'error' => 'Uporabniški račun ni aktiven.', 'email_changed' => false, 'user' => null];
    }

    $ime = trim( $ime );
    $priimek = trim( $priimek );
    $email = user_normalize_email( $email );

    $fieldError = user_validate_basic_fields( $ime, $priimek, $email );
    if ( $fieldError !== null ) {
        return ['ok' => false, 'error' => $fieldError, 'email_changed' => false, 'user' => null];
    }

    $isCustomer = ( (int) $existing['id_vloge'] === ROLE_STRANKA );
    $validatedAddress = null;
    if ( $address !== null ) {
        if ( ! $isCustomer ) {
            return ['ok' => false, 'error' => 'Naslov stranke je mogoče shraniti samo za stranke.', 'email_changed' => false, 'user' => null];
        }
        $addressCheck = user_validate_address( $pdo, $address );
        if ( ! $addressCheck['ok'] || $addressCheck['data'] === null ) {
            return ['ok' => false, 'error' => $addressCheck['error'], 'email_changed' => false, 'user' => null];
        }
        $validatedAddress = $addressCheck['data'];
    }

    if ( user_email_exists( $pdo, $email, $userId ) ) {
        return ['ok' => false, 'error' => 'Ta e-poštni naslov že uporablja drug račun.', 'email_changed' => false, 'user' => null];
    }

    $emailChanged = user_normalize_email( (string) $existing['email'] ) !== $email;
    try {
        user_run_in_transaction( $pdo, function ( PDO $tx ) use ( $userId, $ime, $priimek, $email, $existing, $isCustomer, $validatedAddress ): void {
            $emailPotrjen = $isCustomer
                ? user_customer_email_status( $tx, $userId, $email )
                : (int) $existing['email_potrjen'];
            $stmt = $tx->prepare(
                'UPDATE uporabnik
                 SET ime = :ime,
                     priimek = :priimek,
                     email = :email,
                     email_potrjen = :email_potrjen
                 WHERE id_uporabnika = :id_uporabnika'
            );
            $stmt->execute([
                ':ime' => $ime,
                ':priimek' => $priimek,
                ':email' => $email,
                ':email_potrjen' => $emailPotrjen,
                ':id_uporabnika' => $userId,
            ]);

            if ( $validatedAddress !== null ) {
                user_save_customer_address_internal( $tx, $userId, $validatedAddress );
            }
        } );
    } catch ( PDOException $e ) {
        if ( $e->getCode() === '23000' ) {
            return ['ok' => false, 'error' => 'Ta e-poštni naslov že uporablja drug račun.', 'email_changed' => false, 'user' => null];
        }
        throw $e;
    }

    if ( session_status() === PHP_SESSION_ACTIVE && (int) ( $_SESSION['id_uporabnika'] ?? 0 ) === $userId ) {
        $_SESSION['ime_priimek'] = $ime . ' ' . $priimek;
    }

    return [
        'ok' => true,
        'error' => null,
        'email_changed' => $emailChanged,
        'user' => user_find_with_address( $pdo, $userId ),
    ];
}

function user_change_own_password(
    PDO $pdo,
    int $userId,
    string $currentPassword,
    string $newPassword,
    string $confirmPassword
): array {
    if ( $currentPassword === '' ) {
        return ['ok' => false, 'error' => 'Vnesite trenutno geslo.'];
    }

    $passwordError = user_validate_password( $newPassword );
    if ( $passwordError !== null ) {
        return ['ok' => false, 'error' => $passwordError];
    }

    if ( $newPassword !== $confirmPassword ) {
        return ['ok' => false, 'error' => 'Novo geslo in potrditev gesla se ne ujemata.'];
    }

    if ( $currentPassword === $newPassword ) {
        return ['ok' => false, 'error' => 'Novo geslo mora biti drugačno od trenutnega.'];
    }

    $stmt = $pdo->prepare(
        'SELECT geslo_hash, aktiven
         FROM uporabnik
         WHERE id_uporabnika = :id_uporabnika
         LIMIT 1'
    );
    $stmt->execute([':id_uporabnika' => $userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ( ! $row || (int) $row['aktiven'] !== 1 ) {
        return ['ok' => false, 'error' => 'Uporabniški račun ni aktiven.'];
    }

    if ( ! password_verify( $currentPassword, (string) $row['geslo_hash'] ) ) {
        return ['ok' => false, 'error' => 'Trenutno geslo ni pravilno.'];
    }

    $update = $pdo->prepare(
        'UPDATE uporabnik
         SET geslo_hash = :geslo_hash
         WHERE id_uporabnika = :id_uporabnika'
    );
    $update->execute([
        ':geslo_hash' => hash_password( $newPassword ),
        ':id_uporabnika' => $userId,
    ]);

    if ( session_status() === PHP_SESSION_ACTIVE && (int) ( $_SESSION['id_uporabnika'] ?? 0 ) === $userId ) {
        session_regenerate_id(true);
    }

    return ['ok' => true, 'error' => null];
}

/* ============================================================================
 * 5. PRIVILEGIRANE OPERACIJE OSEBJA (ADMIN -> PRODAJALCI, PRODAJALEC -> STRANKE)
 * ========================================================================== */

function user_staff_list(
    PDO $pdo,
    array $actor,
    int $targetRoleId,
    ?bool $onlyActive = null,
    string $search = ''
): array {
    $authError = user_assert_staff_can_manage_role( $actor, $targetRoleId );
    if ( $authError !== null ) {
        return ['ok' => false, 'error' => $authError, 'users' => []];
    }

    $conditions = ['u.id_vloge = :id_vloge'];
    $params = [':id_vloge' => $targetRoleId];

    if ( $onlyActive !== null ) {
        $conditions[] = 'u.aktiven = :aktiven';
        $params[':aktiven'] = $onlyActive ? 1 : 0;
    }

    $search = trim( $search );
    if ( $search !== '' ) {
        $like = '%' . $search . '%';
        $conditions[] = '(u.ime LIKE :s_ime OR u.priimek LIKE :s_priimek OR u.email LIKE :s_email)';
        $params[':s_ime'] = $like;
        $params[':s_priimek'] = $like;
        $params[':s_email'] = $like;
    }

    $sql = 'SELECT u.id_uporabnika, u.id_vloge, u.ime, u.priimek, u.email, u.email_potrjen, u.aktiven,
                   n.ulica, n.hisna_stevilka, n.postna_stevilka
            FROM uporabnik u
            LEFT JOIN naslov_stranke n ON n.id_uporabnika = u.id_uporabnika
            WHERE ' . implode( ' AND ', $conditions ) . '
            ORDER BY u.aktiven DESC, u.priimek ASC, u.ime ASC, u.id_uporabnika ASC';

    $stmt = $pdo->prepare( $sql );
    $stmt->execute( $params );

    return ['ok' => true, 'error' => null, 'users' => $stmt->fetchAll(PDO::FETCH_ASSOC)];
}

function user_staff_create_seller(
    PDO $pdo,
    array $adminActor,
    string $ime,
    string $priimek,
    string $email,
    string $password
): array {
    $authError = user_assert_staff_can_manage_role( $adminActor, ROLE_PRODAJALEC );
    if ( $authError !== null ) {
        return ['ok' => false, 'error' => $authError, 'id_uporabnika' => null, 'user' => null];
    }

    $ime = trim( $ime );
    $priimek = trim( $priimek );
    $email = user_normalize_email( $email );

    $fieldError = user_validate_basic_fields( $ime, $priimek, $email );
    if ( $fieldError !== null ) {
        return ['ok' => false, 'error' => $fieldError, 'id_uporabnika' => null, 'user' => null];
    }

    $passwordError = user_validate_password( $password );
    if ( $passwordError !== null ) {
        return ['ok' => false, 'error' => $passwordError, 'id_uporabnika' => null, 'user' => null];
    }

    if ( user_email_exists( $pdo, $email ) ) {
        return ['ok' => false, 'error' => 'Uporabnik s tem e-poštnim naslovom že obstaja.', 'id_uporabnika' => null, 'user' => null];
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO uporabnik (id_vloge, ime, priimek, email, geslo_hash, email_potrjen, aktiven)
             VALUES (:id_vloge, :ime, :priimek, :email, :geslo_hash, 1, 1)'
        );
        $stmt->execute([
            ':id_vloge' => ROLE_PRODAJALEC,
            ':ime' => $ime,
            ':priimek' => $priimek,
            ':email' => $email,
            ':geslo_hash' => hash_password( $password ),
        ]);
    } catch ( PDOException $e ) {
        if ( $e->getCode() === '23000' ) {
            return ['ok' => false, 'error' => 'Uporabnik s tem e-poštnim naslovom že obstaja.', 'id_uporabnika' => null, 'user' => null];
        }
        throw $e;
    }

    $newId = (int) $pdo->lastInsertId();

    return [
        'ok' => true,
        'error' => null,
        'id_uporabnika' => $newId,
        'user' => user_find_by_id( $pdo, $newId ),
    ];
}

function user_staff_create_customer(
    PDO $pdo,
    array $sellerActor,
    string $ime,
    string $priimek,
    string $email,
    string $password,
    array $address,
    bool $emailPotrjen = true
): array {
    $authError = user_assert_staff_can_manage_role( $sellerActor, ROLE_STRANKA );
    if ( $authError !== null ) {
        return ['ok' => false, 'error' => $authError, 'id_uporabnika' => null, 'user' => null];
    }

    $ime = trim( $ime );
    $priimek = trim( $priimek );
    $email = user_normalize_email( $email );

    $fieldError = user_validate_basic_fields( $ime, $priimek, $email );
    if ( $fieldError !== null ) {
        return ['ok' => false, 'error' => $fieldError, 'id_uporabnika' => null, 'user' => null];
    }

    $passwordError = user_validate_password( $password );
    if ( $passwordError !== null ) {
        return ['ok' => false, 'error' => $passwordError, 'id_uporabnika' => null, 'user' => null];
    }

    $addressCheck = user_validate_address( $pdo, $address );
    if ( ! $addressCheck['ok'] || $addressCheck['data'] === null ) {
        return ['ok' => false, 'error' => $addressCheck['error'], 'id_uporabnika' => null, 'user' => null];
    }

    if ( user_email_exists( $pdo, $email ) ) {
        return ['ok' => false, 'error' => 'Uporabnik s tem e-poštnim naslovom že obstaja.', 'id_uporabnika' => null, 'user' => null];
    }

    $validatedAddress = $addressCheck['data'];

    try {
        $newId = user_run_in_transaction( $pdo, function ( PDO $tx ) use ( $ime, $priimek, $email, $password, $emailPotrjen, $validatedAddress ): int {
            $stmt = $tx->prepare(
                'INSERT INTO uporabnik (id_vloge, ime, priimek, email, geslo_hash, email_potrjen, aktiven)
                 VALUES (:id_vloge, :ime, :priimek, :email, :geslo_hash, :email_potrjen, 1)'
            );
            $stmt->execute([
                ':id_vloge' => ROLE_STRANKA,
                ':ime' => $ime,
                ':priimek' => $priimek,
                ':email' => $email,
                ':geslo_hash' => hash_password( $password ),
                ':email_potrjen' => $emailPotrjen ? 1 : 0,
            ]);

            $id = (int) $tx->lastInsertId();
            user_save_customer_address_internal( $tx, $id, $validatedAddress );

            return $id;
        } );
    } catch ( PDOException $e ) {
        if ( $e->getCode() === '23000' ) {
            return ['ok' => false, 'error' => 'Uporabnik s tem e-poštnim naslovom že obstaja ali pa naslov ni veljaven.', 'id_uporabnika' => null, 'user' => null];
        }
        throw $e;
    }

    return [
        'ok' => true,
        'error' => null,
        'id_uporabnika' => $newId,
        'user' => user_find_with_address( $pdo, $newId ),
    ];
}

function user_staff_update(
    PDO $pdo,
    array $actor,
    int $targetUserId,
    array $data,
    ?array $address = null
): array {
    $existing = user_find_by_id( $pdo, $targetUserId );
    if ( $existing === null ) {
        return ['ok' => false, 'error' => 'Uporabnik ne obstaja.', 'user' => null];
    }

    $targetRoleId = (int) $existing['id_vloge'];
    $authError = user_assert_staff_can_manage_role( $actor, $targetRoleId );
    if ( $authError !== null ) {
        return ['ok' => false, 'error' => $authError, 'user' => null];
    }

    $ime = trim( (string) ( $data['ime'] ?? $existing['ime'] ) );
    $priimek = trim( (string) ( $data['priimek'] ?? $existing['priimek'] ) );
    $email = user_normalize_email( (string) ( $data['email'] ?? $existing['email'] ) );
    $emailPotrjen = array_key_exists( 'email_potrjen', $data )
        ? ( (int) (bool) $data['email_potrjen'] )
        : (int) $existing['email_potrjen'];

    $fieldError = user_validate_basic_fields( $ime, $priimek, $email );
    if ( $fieldError !== null ) {
        return ['ok' => false, 'error' => $fieldError, 'user' => null];
    }

    $validatedAddress = null;
    if ( $address !== null ) {
        if ( $targetRoleId !== ROLE_STRANKA ) {
            return ['ok' => false, 'error' => 'Naslov stranke je mogoče shraniti samo za stranke.', 'user' => null];
        }
        $addressCheck = user_validate_address( $pdo, $address );
        if ( ! $addressCheck['ok'] || $addressCheck['data'] === null ) {
            return ['ok' => false, 'error' => $addressCheck['error'], 'user' => null];
        }
        $validatedAddress = $addressCheck['data'];
    }

    if ( user_email_exists( $pdo, $email, $targetUserId ) ) {
        return ['ok' => false, 'error' => 'Ta e-poštni naslov že uporablja drug račun.', 'user' => null];
    }

    try {
        user_run_in_transaction( $pdo, function ( PDO $tx ) use ( $targetUserId, $targetRoleId, $ime, $priimek, $email, $emailPotrjen, $validatedAddress ): void {
            if ( $targetRoleId === ROLE_STRANKA ) {
                $emailPotrjen = user_customer_email_status( $tx, $targetUserId, $email );
            }
            $stmt = $tx->prepare(
                'UPDATE uporabnik
                 SET ime = :ime,
                     priimek = :priimek,
                     email = :email,
                     email_potrjen = :email_potrjen
                 WHERE id_uporabnika = :id_uporabnika'
            );
            $stmt->execute([
                ':ime' => $ime,
                ':priimek' => $priimek,
                ':email' => $email,
                ':email_potrjen' => $emailPotrjen,
                ':id_uporabnika' => $targetUserId,
            ]);

            if ( $validatedAddress !== null ) {
                user_save_customer_address_internal( $tx, $targetUserId, $validatedAddress );
            }
        } );
    } catch ( PDOException $e ) {
        if ( $e->getCode() === '23000' ) {
            return ['ok' => false, 'error' => 'Ta e-poštni naslov že uporablja drug račun.', 'user' => null];
        }
        throw $e;
    }

    return [
        'ok' => true,
        'error' => null,
        'user' => user_find_with_address( $pdo, $targetUserId ),
    ];
}

function user_staff_set_password(
    PDO $pdo,
    array $actor,
    int $targetUserId,
    string $newPassword
): array {
    $existing = user_find_by_id( $pdo, $targetUserId );
    if ( $existing === null ) {
        return ['ok' => false, 'error' => 'Uporabnik ne obstaja.'];
    }

    $authError = user_assert_staff_can_manage_role( $actor, (int) $existing['id_vloge'] );
    if ( $authError !== null ) {
        return ['ok' => false, 'error' => $authError];
    }

    $passwordError = user_validate_password( $newPassword );
    if ( $passwordError !== null ) {
        return ['ok' => false, 'error' => $passwordError];
    }

    $stmt = $pdo->prepare(
        'UPDATE uporabnik
         SET geslo_hash = :geslo_hash
         WHERE id_uporabnika = :id_uporabnika'
    );
    $stmt->execute([
        ':geslo_hash' => hash_password( $newPassword ),
        ':id_uporabnika' => $targetUserId,
    ]);

    return ['ok' => true, 'error' => null];
}

function user_staff_set_active(
    PDO $pdo,
    array $actor,
    int $targetUserId,
    bool $active
): array {
    $existing = user_find_by_id( $pdo, $targetUserId );
    if ( $existing === null ) {
        return ['ok' => false, 'error' => 'Uporabnik ne obstaja.'];
    }

    if ( (int) ( $actor['id_uporabnika'] ?? 0 ) === $targetUserId && ! $active ) {
        return ['ok' => false, 'error' => 'Lastnega računa ne morete deaktivirati.'];
    }

    if ( (int) $existing['id_vloge'] === ROLE_ADMIN && ! $active ) {
        return ['ok' => false, 'error' => 'Administratorskega računa ni mogoče deaktivirati.'];
    }

    $authError = user_assert_staff_can_manage_role( $actor, (int) $existing['id_vloge'] );
    if ( $authError !== null ) {
        return ['ok' => false, 'error' => $authError];
    }

    $stmt = $pdo->prepare(
        'UPDATE uporabnik
         SET aktiven = :aktiven
         WHERE id_uporabnika = :id_uporabnika'
    );
    $stmt->execute([
        ':aktiven' => $active ? 1 : 0,
        ':id_uporabnika' => $targetUserId,
    ]);

    return ['ok' => true, 'error' => null];
}
