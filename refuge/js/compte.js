function creerBoutonDeconnexion() {
    const formulaire = document.createElement('form');
    formulaire.method = 'post';
    formulaire.action = 'deconnexion.php';

    const bouton = document.createElement('button');
    bouton.type = 'submit';
    bouton.textContent = 'Déconnexion';

    formulaire.appendChild(bouton);
    return formulaire;
}

function afficherConnecte(email) {
    // Bandeau en haut à droite
    const compte = document.querySelector('.compte');
    if (compte) {
        compte.innerHTML = '';
        const texte = document.createElement('span');
        texte.textContent = email;
        compte.appendChild(texte);
        compte.appendChild(creerBoutonDeconnexion());
    }

    // Menu mobile
    const liens = document.querySelector('.menu .liens');
    if (liens) {
        liens.querySelectorAll('a[href="connexion.html"], a[href="inscription.html"]')
            .forEach(lien => lien.remove());
        liens.appendChild(creerBoutonDeconnexion());
    }
}

fetch('etat.php')
    .then(reponse => reponse.json())
    .then(etat => {
        if (etat.connecte) {
            afficherConnecte(etat.email);
        }
    })
    .catch(() => {});
