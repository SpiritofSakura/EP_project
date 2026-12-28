<?php
declare(strict_types=1);

require_once __DIR__ . '/users.php';

/**
 * Odstrani presledke in dvopičja (npr. iz izpisa openssl) ter pretvori v male črke.
 */
function cert_normalize_fingerprint( string $raw ): string
{
    $cleaned = preg_replace( '/[\s:]+/', '', trim( $raw ) );

    return strtolower( $cleaned ?? '' );
}

/**
 * Preveri, ali uporabniški zapis obstaja in pripada vlogi prodajalec.
 */
function cert_is_valid_seller( ?array $user ): bool
{
    if ( $user === null ) {
        return false;
    }

    return (int) $user['id_vloge'] === ROLE_PRODAJALEC;
}

/**
 * Validira SHA-256 prstni odtis za stolpec certifikat.fingerprint (char(64), 64 znakov 0-9, a-f).
 *
 * @return array{ok: bool, error: ?string, fingerprint: ?string}
 */
function cert_validate_fingerprint( string $raw ): array
{
    $fp = cert_normalize_fingerprint( $raw );
    if ( $fp === '' ) {
        return ['ok' => false, 'error' => 'Vnesite SHA-256 prstni odtis certifikata.', 'fingerprint' => null];
    }

    if ( preg_match( '/\A[0-9a-f]{64}\z/', $fp ) !== 1 ) {
        return [
            'ok' => false,
            'error' => 'Neveljaven SHA-256 prstni odtis (pričakovanih je natanko 64 šestnajstiških znakov 0-9, a-f; dvopičja so dovoljena).',
            'fingerprint' => null,
        ];
    }

    return ['ok' => true, 'error' => null, 'fingerprint' => $fp];
}

function cert_fingerprint_exists( PDO $pdo, string $fingerprint ): bool
{
    $fp = cert_normalize_fingerprint( $fingerprint );
    if ( $fp === '' ) {
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT 1
         FROM certifikat
         WHERE fingerprint = :fingerprint
         LIMIT 1'
    );
    $stmt->execute( [':fingerprint' => $fp] );

    return (bool) $stmt->fetchColumn();
}

/**
 * Vrne vse certifikate izbranega uporabnika.
 *
 * @return array<int, array<string, mixed>>
 */
function cert_list_for_user( PDO $pdo, int $userId ): array
{
    if ( $userId <= 0 ) {
        return [];
    }

    $stmt = $pdo->prepare(
        'SELECT id_certifikata, id_uporabnika, fingerprint, aktiven
         FROM certifikat
         WHERE id_uporabnika = :id_uporabnika
         ORDER BY aktiven DESC, id_certifikata ASC'
    );
    $stmt->execute( [':id_uporabnika' => $userId] );

    return $stmt->fetchAll( PDO::FETCH_ASSOC );
}

/**
 * Administrator doda nov certifikat X.509 obstoječemu prodajalcu.
 *
 * @return array{ok: bool, error: ?string, id_certifikata: ?int, cert: ?array<string, mixed>}
 */
function cert_add_for_seller(
    PDO $pdo,
    array $adminActor,
    int $sellerId,
    string $rawFingerprint,
    bool $active = true
): array {
    $authError = user_assert_staff_can_manage_role( $adminActor, ROLE_PRODAJALEC );
    if ( $authError !== null ) {
        return ['ok' => false, 'error' => $authError, 'id_certifikata' => null, 'cert' => null];
    }

    $seller = user_find_by_id( $pdo, $sellerId );
    if ( ! cert_is_valid_seller( $seller ) ) {
        return ['ok' => false, 'error' => 'Račun prodajalca ne obstaja.', 'id_certifikata' => null, 'cert' => null];
    }

    $fpCheck = cert_validate_fingerprint( $rawFingerprint );
    if ( ! $fpCheck['ok'] ) {
        return ['ok' => false, 'error' => $fpCheck['error'], 'id_certifikata' => null, 'cert' => null];
    }
    if ( $fpCheck['fingerprint'] === null ) {
        return ['ok' => false, 'error' => 'Neveljaven SHA-256 prstni odtis.', 'id_certifikata' => null, 'cert' => null];
    }

    $fingerprint = $fpCheck['fingerprint'];
    if ( cert_fingerprint_exists( $pdo, $fingerprint ) ) {
        return ['ok' => false, 'error' => 'Ta SHA-256 prstni odtis certifikata je že v uporabi.', 'id_certifikata' => null, 'cert' => null];
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO certifikat (id_uporabnika, fingerprint, aktiven)
             VALUES (:id_uporabnika, :fingerprint, :aktiven)'
        );
        $stmt->execute( [
            ':id_uporabnika' => $sellerId,
            ':fingerprint' => $fingerprint,
            ':aktiven' => $active ? 1 : 0,
        ] );
    } catch ( PDOException $e ) {
        if ( $e->getCode() === '23000' ) {
            return ['ok' => false, 'error' => 'Ta SHA-256 prstni odtis certifikata je že v uporabi ali ne ustreza obliki.', 'id_certifikata' => null, 'cert' => null];
        }
        throw $e;
    }

    $certId = (int) $pdo->lastInsertId();
    $fetch = $pdo->prepare(
        'SELECT id_certifikata, id_uporabnika, fingerprint, aktiven
         FROM certifikat
         WHERE id_certifikata = :id_certifikata
         LIMIT 1'
    );
    $fetch->execute( [':id_certifikata' => $certId] );
    $cert = $fetch->fetch( PDO::FETCH_ASSOC );

    return [
        'ok' => true,
        'error' => null,
        'id_certifikata' => $certId,
        'cert' => $cert ?: null,
    ];
}

/**
 * Administrator aktivira ali deaktivira certifikat izbranega prodajalca (brez DELETE).
 *
 * @return array{ok: bool, error: ?string}
 */
function cert_set_active_for_seller(
    PDO $pdo,
    array $adminActor,
    int $sellerId,
    int $certId,
    bool $active
): array {
    $authError = user_assert_staff_can_manage_role( $adminActor, ROLE_PRODAJALEC );
    if ( $authError !== null ) {
        return ['ok' => false, 'error' => $authError];
    }

    if ( $certId <= 0 ) {
        return ['ok' => false, 'error' => 'Neveljaven identifikator certifikata.'];
    }

    $seller = user_find_by_id( $pdo, $sellerId );
    if ( ! cert_is_valid_seller( $seller ) ) {
        return ['ok' => false, 'error' => 'Račun prodajalca ne obstaja.'];
    }

    $check = $pdo->prepare(
        'SELECT id_certifikata
         FROM certifikat
         WHERE id_certifikata = :id_certifikata
           AND id_uporabnika = :id_uporabnika
         LIMIT 1'
    );
    $check->execute( [
        ':id_certifikata' => $certId,
        ':id_uporabnika' => $sellerId,
    ] );
    if ( ! $check->fetchColumn() ) {
        return ['ok' => false, 'error' => 'Certifikat za tega prodajalca ne obstaja.'];
    }

    $stmt = $pdo->prepare(
        'UPDATE certifikat
         SET aktiven = :aktiven
         WHERE id_certifikata = :id_certifikata
           AND id_uporabnika = :id_uporabnika'
    );
    $stmt->execute( [
        ':aktiven' => $active ? 1 : 0,
        ':id_certifikata' => $certId,
        ':id_uporabnika' => $sellerId,
    ] );

    return ['ok' => true, 'error' => null];
}

/**
 * Administrator v eni atomarni transakciji ustvari prodajalca in (po želji) poveže začetni certifikat X.509.
 *
 * @return array{ok: bool, error: ?string, id_uporabnika: ?int, user: ?array<string, mixed>}
 */
function user_staff_create_seller_with_cert(
    PDO $pdo,
    array $adminActor,
    string $ime,
    string $priimek,
    string $email,
    string $password,
    string $rawFingerprint = ''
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

    if ( mb_strlen( $ime, 'UTF-8' ) > 50 ) {
        return ['ok' => false, 'error' => 'Vnesite veljavno ime (največ 50 znakov).', 'id_uporabnika' => null, 'user' => null];
    }

    if ( mb_strlen( $priimek, 'UTF-8' ) > 50 ) {
        return ['ok' => false, 'error' => 'Vnesite veljaven priimek (največ 50 znakov).', 'id_uporabnika' => null, 'user' => null];
    }

    $passwordError = user_validate_password( $password );
    if ( $passwordError !== null ) {
        return ['ok' => false, 'error' => $passwordError, 'id_uporabnika' => null, 'user' => null];
    }

    $fingerprint = null;
    if ( trim( $rawFingerprint ) !== '' ) {
        $fpCheck = cert_validate_fingerprint( $rawFingerprint );
        if ( ! $fpCheck['ok'] ) {
            return ['ok' => false, 'error' => $fpCheck['error'], 'id_uporabnika' => null, 'user' => null];
        }
        if ( $fpCheck['fingerprint'] === null ) {
            return ['ok' => false, 'error' => 'Neveljaven SHA-256 prstni odtis.', 'id_uporabnika' => null, 'user' => null];
        }
        $fingerprint = $fpCheck['fingerprint'];

        if ( cert_fingerprint_exists( $pdo, $fingerprint ) ) {
            return ['ok' => false, 'error' => 'Ta SHA-256 prstni odtis certifikata je že v uporabi.', 'id_uporabnika' => null, 'user' => null];
        }
    }

    if ( user_email_exists( $pdo, $email ) ) {
        return ['ok' => false, 'error' => 'Uporabnik s tem e-poštnim naslovom že obstaja.', 'id_uporabnika' => null, 'user' => null];
    }

    try {
        $newId = user_run_in_transaction( $pdo, function ( PDO $tx ) use ( $ime, $priimek, $email, $password, $fingerprint ): int {
            $stmt = $tx->prepare(
                'INSERT INTO uporabnik (id_vloge, ime, priimek, email, geslo_hash, email_potrjen, aktiven)
                 VALUES (:id_vloge, :ime, :priimek, :email, :geslo_hash, 1, 1)'
            );
            $stmt->execute( [
                ':id_vloge' => ROLE_PRODAJALEC,
                ':ime' => $ime,
                ':priimek' => $priimek,
                ':email' => $email,
                ':geslo_hash' => hash_password( $password ),
            ] );

            $id = (int) $tx->lastInsertId();

            if ( $fingerprint !== null ) {
                $certStmt = $tx->prepare(
                    'INSERT INTO certifikat (id_uporabnika, fingerprint, aktiven)
                     VALUES (:id_uporabnika, :fingerprint, 1)'
                );
                $certStmt->execute( [
                    ':id_uporabnika' => $id,
                    ':fingerprint' => $fingerprint,
                ] );
            }

            return $id;
        } );
    } catch ( PDOException $e ) {
        if ( $e->getCode() === '23000' ) {
            $msg = $e->getMessage();
            if ( str_contains( $msg, 'uq_certifikat_fingerprint' ) ) {
                return ['ok' => false, 'error' => 'Ta SHA-256 prstni odtis certifikata je že v uporabi.', 'id_uporabnika' => null, 'user' => null];
            }
            if ( str_contains( $msg, 'uq_uporabnik_email' ) ) {
                return ['ok' => false, 'error' => 'Uporabnik s tem e-poštnim naslovom že obstaja.', 'id_uporabnika' => null, 'user' => null];
            }

            return ['ok' => false, 'error' => 'Podatkov ni bilo mogoče shraniti zaradi omejitve baze.', 'id_uporabnika' => null, 'user' => null];
        }
        throw $e;
    }

    return [
        'ok' => true,
        'error' => null,
        'id_uporabnika' => $newId,
        'user' => user_find_by_id( $pdo, $newId ),
    ];
}
