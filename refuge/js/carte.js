const map = L.map('map').setView([49.82, 2.33], 10);
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19,
    attribution: '&copy; contributeurs <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
}).addTo(map);

const couleursCentres = {
    Ouvert: '#198754',
    Complet: '#ffc107',
    'Fermé': '#6c757d',
};

const couleursZones = {
    1: '#dc3545', // danger immédiat
    2: '#fd7e14', // proximité
    3: '#ffc107', // vigilance
};

const calqueCentres = L.layerGroup().addTo(map);
const calqueZones = L.layerGroup().addTo(map);
let marqueurUtilisateur = null;
let centresCharges = [];
let positionLocale = null;

function escapeHtml(valeur) {
    return String(valeur ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function distanceKm(lat1, lon1, lat2, lon2) {
    const r = 6371;
    const toRad = deg => (deg * Math.PI) / 180;
    const dLat = toRad(lat2 - lat1);
    const dLon = toRad(lon2 - lon1);
    const a = Math.sin(dLat / 2) ** 2
        + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLon / 2) ** 2;
    return 2 * r * Math.asin(Math.sqrt(Math.min(1, Math.max(0, a))));
}

function trierCentres(centres, pos) {
    const ordreEtat = { Ouvert: 0, Complet: 1, 'Fermé': 2 };
    return centres
        .map(c => ({
            ...c,
            distanceLocale: pos ? distanceKm(pos.lat, pos.lng, c.lat, c.lng) : null,
        }))
        .sort((a, b) => {
            const cmpEtat = (ordreEtat[a.etat] ?? 9) - (ordreEtat[b.etat] ?? 9);
            if (cmpEtat !== 0) {
                return cmpEtat;
            }
            if (a.distanceLocale !== null && b.distanceLocale !== null) {
                return a.distanceLocale - b.distanceLocale;
            }
            return a.nom.localeCompare(b.nom, 'fr');
        });
}

function afficherMarqueursCentres(centres) {
    calqueCentres.clearLayers();
    centres.forEach(c => {
        const couleur = couleursCentres[c.etat] || '#6c757d';
        const infosDistance = c.distanceLocale !== null
            ? `<br>Distance : ${c.distanceLocale.toFixed(1).replace('.', ',')} km`
            : '';
        L.circleMarker([c.lat, c.lng], {
            radius: 10,
            color: '#212529',
            weight: 1,
            fillColor: couleur,
            fillOpacity: 1,
        })
            .bindPopup(
                `<strong>${escapeHtml(c.nom)}</strong><br>`
                + `${escapeHtml(c.commune)}<br>`
                + `${escapeHtml(c.etat)} – ${escapeHtml(c.dispo)} / ${escapeHtml(c.capacite)} places`
                + `${infosDistance}<br>`
                + `<a href="centre.html?id=${encodeURIComponent(c.id)}">Voir la fiche</a>`
            )
            .addTo(calqueCentres);
    });
}

function afficherListeCentres(centres) {
    const conteneur = document.getElementById('liste-centres');
    if (!conteneur) {
        return;
    }
    conteneur.innerHTML = '';

    // Ne propose pas les centres fermés dans la liste d'accueil (ils restent visibles sur la carte)
    const proposes = centres.filter(c => c.etat !== 'Fermé').slice(0, 6);
    if (proposes.length === 0) {
        const vide = document.createElement('p');
        vide.textContent = 'Aucun centre ouvert disponible.';
        conteneur.appendChild(vide);
        return;
    }

    proposes.forEach(c => {
        const bloc = document.createElement('div');
        bloc.className = 'centre-item';

        const lien = document.createElement('a');
        lien.href = `centre.html?id=${encodeURIComponent(c.id)}`;
        const nom = document.createElement('strong');
        nom.textContent = c.nom;
        lien.appendChild(nom);

        const details = document.createElement('p');
        const dist = c.distanceLocale !== null
            ? ` · ${c.distanceLocale.toFixed(1).replace('.', ',')} km`
            : '';
        details.textContent = `${c.commune} · ${c.etat} (${c.dispo} places)${dist}`;

        bloc.appendChild(lien);
        bloc.appendChild(details);
        conteneur.appendChild(bloc);
    });
}

function afficherZonesIncidents(zones) {
    calqueZones.clearLayers();
    zones.forEach(z => {
        const couleur = couleursZones[z.zone_level] || '#dc3545';
        L.circle([z.lat, z.lng], {
            radius: z.rayon_m,
            color: couleur,
            fillOpacity: 0.2,
        })
            .bindPopup(
                `<strong>${escapeHtml(z.reference)}</strong> – ${escapeHtml(z.type)}<br>`
                + `${escapeHtml(z.commune)} · Niveau ${escapeHtml(z.niveau)} (${escapeHtml(z.etat)})<br>`
                + `${escapeHtml(z.description)}`
            )
            .addTo(calqueZones);
    });
}

function formaterDateFr(dateSql) {
    const date = new Date(String(dateSql).replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) {
        return String(dateSql);
    }
    return date.toLocaleString('fr-FR', {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function afficherBandeauAlerte(alertes) {
    const bandeau = document.querySelector('.alerte');
    if (!bandeau) {
        return;
    }
    if (alertes.length === 0) {
        bandeau.hidden = true;
        return;
    }
    bandeau.hidden = false;
    const alerte = alertes[0];

    const titre = bandeau.querySelector('.alerte-titre');
    if (titre) {
        titre.textContent = '';
        const icone = document.createElement('i');
        icone.className = 'bi bi-exclamation-triangle';
        titre.appendChild(icone);
        const lieu = alerte.commune ? ` à ${alerte.commune}` : '';
        titre.appendChild(
            document.createTextNode(` ${alerte.type.toUpperCase()} — Niveau ${alerte.niveau}${lieu}`)
        );
    }

    const paragraphe = bandeau.querySelector('p');
    if (paragraphe) {
        paragraphe.textContent = alerte.texte;
    }

    const meta = bandeau.querySelector('small');
    if (meta) {
        meta.textContent = `Émetteur : ${alerte.provenance} · publié le ${formaterDateFr(alerte.date_publication)}`;
    }
}

async function initialiserCarte() {
    const conteneurListe = document.getElementById('liste-centres');
    try {
        const [centres, donneesAlertes] = await Promise.all([
            RefugeAPI.getCentres(),
            RefugeAPI.getAlertes(),
        ]);

        centresCharges = centres;
        const tries = trierCentres(centresCharges, positionLocale);
        afficherMarqueursCentres(tries);
        afficherListeCentres(tries);
        afficherZonesIncidents(donneesAlertes.zones_incidents);
        afficherBandeauAlerte(donneesAlertes.alertes);
    } catch (err) {
        if (conteneurListe) {
            conteneurListe.textContent = `Erreur de chargement : ${err.message}`;
        }
    }
}

// Position de l'utilisateur : uniquement après autorisation, calcul local (jamais envoyée ni stockée)
const btnGps = document.getElementById('btn-gps');
const msgGps = document.getElementById('gps-msg');

if (btnGps && msgGps) {
    btnGps.addEventListener('click', () => {
        if (!navigator.geolocation) {
            msgGps.textContent = 'Géolocalisation non disponible.';
            return;
        }
        msgGps.textContent = 'Recherche de votre position...';
        navigator.geolocation.getCurrentPosition(
            pos => {
                positionLocale = {
                    lat: pos.coords.latitude,
                    lng: pos.coords.longitude,
                };
                if (marqueurUtilisateur) {
                    marqueurUtilisateur.setLatLng([positionLocale.lat, positionLocale.lng]);
                } else {
                    marqueurUtilisateur = L.marker([positionLocale.lat, positionLocale.lng])
                        .addTo(map)
                        .bindPopup('Vous êtes ici');
                }
                marqueurUtilisateur.openPopup();
                map.setView([positionLocale.lat, positionLocale.lng], 12);
                msgGps.textContent = 'Position utilisée localement, non enregistrée.';

                const tries = trierCentres(centresCharges, positionLocale);
                afficherMarqueursCentres(tries);
                afficherListeCentres(tries);
            },
            () => {
                msgGps.textContent = 'Position refusée : saisissez une adresse ou une commune.';
            },
            { enableHighAccuracy: false, timeout: 8000, maximumAge: 60000 }
        );
    });
}

initialiserCarte();
