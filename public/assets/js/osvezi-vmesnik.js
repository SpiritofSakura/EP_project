(() => {
    'use strict';

    let del = document.querySelector('[data-osvezi]');
    if (!del) {
        return;
    }
    const prijava = document.currentScript.dataset.prijava;

    const obvestilo = document.createElement('p');
    obvestilo.className = 'ajax-obvestilo';
    obvestilo.setAttribute('role', 'status');
    del.before(obvestilo);
    let zahteva = null;
    let shranjevanje = false;
    let osveziPoShranitvi = false;
    let zadnjiIzborSlike = 0;

    function preklopiSliko(url, izZgodovine = false) {
        const galerija = del.querySelector('[data-galerija]');
        if (!galerija || galerija.dataset.galerija !== url.searchParams.get('id')) {
            return false;
        }
        if (shranjevanje) {
            return false;
        }

        const slike = galerija.querySelectorAll('[data-velika-slika]');
        const izbraniId = url.searchParams.get('slika');
        const slika = Array.from(slike).find(element => element.dataset.velikaSlika === izbraniId)
            || galerija.querySelector('[data-glavna-slika]');
        const izbira = ++zadnjiIzborSlike;
        obvestilo.classList.remove('auth-error');
        obvestilo.textContent = '';

        function prikaziIzbrano() {
            if (izbira !== zadnjiIzborSlike || !slika.isConnected || shranjevanje) {
                return;
            }
            for (const element of slike) {
                element.hidden = element !== slika;
            }
            for (const povezava of galerija.querySelectorAll('[data-izberi-sliko]')) {
                if (povezava.dataset.izberiSliko === slika.dataset.velikaSlika) {
                    povezava.setAttribute('aria-current', 'true');
                    obvestilo.textContent = povezava.getAttribute('aria-label');
                } else {
                    povezava.removeAttribute('aria-current');
                }
            }
            del.querySelector('input[name="slika"]').value = izbraniId ? slika.dataset.velikaSlika : '';
            if (!izZgodovine && url.href !== window.location.href) {
                window.history.pushState(null, '', url);
            }
        }

        if (!slika.hasAttribute('src')) {
            slika.src = slika.dataset.src;
        }
        if (slika.complete && slika.naturalWidth > 0) {
            prikaziIzbrano();
        } else {
            // Staro sliko pustimo vidno, dokler nova ni pripravljena za prikaz.
            slika.decode().then(prikaziIzbrano).catch(() => {
                if (slika.dataset.src && slika.naturalWidth === 0) {
                    slika.removeAttribute('src');
                }
                if (izbira === zadnjiIzborSlike && slika.isConnected && !shranjevanje) {
                    obvestilo.classList.add('auth-error');
                    obvestilo.textContent = 'Slike ni mogoče prikazati. Osvežite stran in poskusite znova.';
                }
            });
        }
        return true;
    }

    async function osvezi(url, podatki = null, izZgodovine = false) {
        if (shranjevanje) {
            // Ob vrnitvi v zgodovini počakamo, da se zapis na strežniku konča.
            if (izZgodovine) {
                osveziPoShranitvi = true;
            }
            return;
        }

        zahteva?.abort();
        const trenutna = new AbortController();
        const iskanje = document.getElementById('iskanje-artiklov');
        const iskalniNiz = iskanje?.value;
        zahteva = trenutna;
        shranjevanje = podatki !== null;
        obvestilo.classList.remove('auth-error');
        obvestilo.textContent = podatki ? 'Shranjujem spremembo …' : 'Nalagam …';
        del.setAttribute('aria-busy', 'true');
        const casovnik = window.setTimeout(() => trenutna.abort(), 15000);

        try {
            const odgovor = await fetch(url, {
                method: podatki ? 'POST' : 'GET',
                body: podatki,
                cache: 'no-store',
                signal: trenutna.signal,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });

            if (zahteva !== trenutna) {
                return;
            }
            if (odgovor.status === 401) {
                window.location.assign(prijava);
                return;
            }

            // PHP lahko izriše tudi nedosegljiv artikel, konflikt ali napako obrazca.
            if (!odgovor.ok && ![404, 409, 422].includes(odgovor.status)) {
                throw new Error('Zahteva ni uspela.');
            }

            const html = await odgovor.text();
            if (zahteva !== trenutna) {
                return;
            }
            const stran = new DOMParser().parseFromString(html, 'text/html');
            const noviDel = stran.getElementById(del.id);
            if (!noviDel) {
                throw new Error('V odgovoru manjka zahtevani del strani.');
            }

            const fokus = document.activeElement;
            const osvezeniDeli = [del];
            for (const dodatenDel of document.querySelectorAll('[data-osvezi-dodatek]')) {
                // Med čakanjem na rezultate lahko uporabnik že piše naslednjo poizvedbo.
                if (dodatenDel === iskanje && iskanje.value !== iskalniNiz) {
                    continue;
                }
                const novDodatek = stran.getElementById(dodatenDel.id);
                if (novDodatek) {
                    osvezeniDeli.push(dodatenDel);
                    dodatenDel.replaceWith(novDodatek);
                }
            }
            const vrniFokus = osvezeniDeli.some(element => element.contains(fokus));
            del.replaceWith(noviDel);
            del = noviDel;
            document.title = stran.title;
            obvestilo.textContent = del.dataset.izpis || (odgovor.ok ? 'Prikaz je osvežen.' : 'Preverite obvestilo na strani.');

            if (!podatki && !izZgodovine && url.href !== window.location.href) {
                window.history.pushState(null, '', url);
            }
            if (vrniFokus) {
                const kontrola = document.getElementById(fokus.id);
                (kontrola && !kontrola.disabled ? kontrola : del).focus({ preventScroll: true });
            }
        } catch (napaka) {
            if (zahteva !== trenutna) {
                return;
            }
            if (izZgodovine) {
                window.location.reload();
                return;
            }
            obvestilo.classList.add('auth-error');
            obvestilo.textContent = podatki
                ? 'Spremembe ni mogoče preveriti. Osvežite stran in preverite stanje.'
                : 'Prikaza ni mogoče osvežiti. Poskusite znova.';
            // Po napaki naj izbirnik znova kaže razvrščanje obstoječega seznama.
            for (const izbira of del.querySelectorAll('select[data-oddaj-ob-spremembi]')) {
                const prejsnja = Array.from(izbira.options).find(moznost => moznost.defaultSelected);
                if (prejsnja) {
                    izbira.value = prejsnja.value;
                }
            }
        } finally {
            window.clearTimeout(casovnik);
            if (zahteva === trenutna) {
                zahteva = null;
                shranjevanje = false;
                del.removeAttribute('aria-busy');
                if (osveziPoShranitvi) {
                    osveziPoShranitvi = false;
                    osvezi(new URL(window.location.href), null, true);
                }
            }
        }
    }

    document.addEventListener('click', (dogodek) => {
        const povezava = dogodek.target.closest('a[data-ajax], a[data-izberi-sliko]');
        if (!povezava || dogodek.defaultPrevented || dogodek.button !== 0 || dogodek.ctrlKey || dogodek.metaKey || dogodek.shiftKey || dogodek.altKey) {
            return;
        }
        dogodek.preventDefault();
        const url = new URL(povezava.href);
        if (!povezava.hasAttribute('data-izberi-sliko') || !preklopiSliko(url)) {
            osvezi(url);
        }
    });

    document.addEventListener('submit', (dogodek) => {
        const obrazec = dogodek.target;
        if (!obrazec.matches('form[data-ajax]') || dogodek.defaultPrevented) {
            return;
        }
        dogodek.preventDefault();
        const podatki = new FormData(obrazec);
        const gumb = dogodek.submitter;
        if (gumb?.name) {
            podatki.set(gumb.name, gumb.value);
        }

        // Polje z imenom "action" lahko v DOM prekrije lastnost obrazec.action.
        const url = new URL(obrazec.getAttribute('action') || window.location.href, document.baseURI);
        const metoda = (obrazec.getAttribute('method') || 'get').toLowerCase();
        if (metoda === 'get') {
            url.search = new URLSearchParams(podatki).toString();
            osvezi(url);
        } else {
            osvezi(url, podatki);
        }
    });

    document.addEventListener('focusout', (dogodek) => {
        const polje = dogodek.target;
        if (polje.matches('input[data-oddaj-ob-spremembi]') && polje.value !== polje.defaultValue) {
            // Če uporabnik zapusti polje s klikom na drug gumb, naj se izvede tisto dejanje.
            if (!dogodek.relatedTarget?.matches('button[type="submit"]:active')) {
                polje.form?.requestSubmit();
            }
        }
    });

    window.addEventListener('popstate', () => {
        const url = new URL(window.location.href);
        if (!preklopiSliko(url, true)) {
            osvezi(url, null, true);
        }
    });
})();
