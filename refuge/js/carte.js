// Carte Leaflet de démonstration (données fictives, à remplacer par l'API REST du back-end)
const map = L.map('map').setView([49.82, 2.33], 10);
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
  maxZoom: 19, attribution: '&copy; contributeurs <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
}).addTo(map);

const couleurs = { OUVERT: '#198754', COMPLET: '#ffc107', 'FERMÉ': '#6c757d' };
const centres = [
  { id: 'CA-001', nom: 'Salle des Fêtes', lat: 49.8697, lng: 2.3597, etat: 'OUVERT', dispo: 23 },
  { id: 'CA-002', nom: 'Gymnase municipal', lat: 49.8600, lng: 2.3900, etat: 'OUVERT', dispo: 110 },
  { id: 'CA-003', nom: 'Gymnase Ailly-sur-Noye', lat: 49.7570, lng: 2.3600, etat: 'COMPLET', dispo: 0 },
  { id: 'CA-005', nom: 'Complexe sportif Coliseum', lat: 49.8941, lng: 2.2958, etat: 'FERMÉ', dispo: 300 }
];
centres.forEach(c => {
  L.circleMarker([c.lat, c.lng], { radius: 10, color: '#212529', weight: 1, fillColor: couleurs[c.etat], fillOpacity: 1 })
    .addTo(map)
    .bindPopup(`<strong>${c.nom}</strong><br>${c.etat} – ${c.dispo} places<br><a href="centre.html?id=${c.id}">Voir la fiche</a>`);
});

// Zone d'incendie (cercle : centre + rayon)
L.circle([49.7506, 2.3667], { radius: 4000, color: '#dc3545', fillOpacity: 0.2 })
  .addTo(map).bindPopup('INC-2026-001 – Incendie de forêt – niveau élevé');

// Position de l'utilisateur : uniquement après autorisation, jamais envoyée ni stockée
const msg = document.getElementById('gps-msg');
document.getElementById('btn-gps').addEventListener('click', () => {
  if (!navigator.geolocation) { msg.textContent = 'Géolocalisation non disponible.'; return; }
  navigator.geolocation.getCurrentPosition(pos => {
    const p = [pos.coords.latitude, pos.coords.longitude];
    L.marker(p).addTo(map).bindPopup('Vous êtes ici').openPopup();
    map.setView(p, 12);
    msg.textContent = 'Position utilisée localement, non enregistrée.';
  }, () => { msg.textContent = 'Position refusée : saisissez une adresse ou une commune.'; });
});
