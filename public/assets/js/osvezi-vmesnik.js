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
    let nalaganje = false;

    async function osvezi(url, podatki = null, izZgodovine = false) {
        nalaganje = true;
        obvestilo.classList.remove('auth-error');
        obvestilo.textContent = podatki ? 'Shranjujem spremembo …' : 'Nalagam …';
        del.setAttribute('aria-busy', 'true');

        try {
            const odgovor = await fetch(url, {
                method: podatki ? 'POST' : 'GET',
                body: podatki,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });

            if (odgovor.status === 401) {
                window.location.assign(prijava);
                return;
            }

            // Tudi pri prepoznanem konfliktu naročila PHP izriše trenutno stanje.
            if (!odgovor.ok && odgovor.status !== 409) {
                throw new Error('Zahteva ni uspela.');
            }

            const html = await odgovor.text();
            const stran = new DOMParser().parseFromString(html, 'text/html');
            const noviDel = stran.getElementById(del.id);
            if (!noviDel) {
                throw new Error('V odgovoru manjka zahtevani del strani.');
            }

            const fokus = document.activeElement;
            const osvezeniDeli = [del];
            for (const dodatenDel of document.querySelectorAll('[data-osvezi-dodatek]')) {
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
            obvestilo.textContent = odgovor.status === 409
                ? 'Stanje se je medtem spremenilo.'
                : (del.dataset.izpis || 'Prikaz je osvežen.');

            if (!podatki && !izZgodovine && url.href !== window.location.href) {
                window.history.pushState(null, '', url);
            }
            if (vrniFokus) {
                const kontrola = document.getElementById(fokus.id);
                (kontrola && !kontrola.disabled ? kontrola : del).focus({ preventScroll: true });
            }
        } catch (napaka) {
            if (izZgodovine) {
                window.location.reload();
                return;
            }
            obvestilo.classList.add('auth-error');
            obvestilo.textContent = podatki
                ? 'Spremembe ni mogoče preveriti. Osvežite stran in preverite stanje.'
                : 'Prikaza ni mogoče osvežiti. Poskusite znova.';
        } finally {
            del.removeAttribute('aria-busy');
            nalaganje = false;
        }
    }

    document.addEventListener('click', (dogodek) => {
        const povezava = dogodek.target.closest('a[data-ajax]');
        if (!povezava || dogodek.defaultPrevented || dogodek.ctrlKey || dogodek.metaKey || dogodek.shiftKey || dogodek.altKey) {
            return;
        }
        dogodek.preventDefault();
        if (!nalaganje) {
            osvezi(new URL(povezava.href));
        }
    });

    document.addEventListener('submit', (dogodek) => {
        const obrazec = dogodek.target;
        if (!obrazec.matches('form[data-ajax]') || dogodek.defaultPrevented) {
            return;
        }
        dogodek.preventDefault();
        if (nalaganje) {
            return;
        }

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

    document.addEventListener('change', (dogodek) => {
        if (dogodek.target.matches('select[data-oddaj-ob-spremembi]')) {
            dogodek.target.form.requestSubmit();
        }
    });

    window.addEventListener('popstate', () => {
        if (nalaganje) {
            window.location.reload();
        } else {
            osvezi(new URL(window.location.href), null, true);
        }
    });
})();
