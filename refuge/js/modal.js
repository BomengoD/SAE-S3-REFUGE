// Fenêtres de confirmation communes (espaces agent et compte)
function ouvrirModal(id) {
    const modal = document.getElementById(id);
    if (modal) {
        modal.style.display = "flex";
    }
}

function fermerModal(id) {
    const modal = document.getElementById(id);
    if (modal) {
        modal.style.display = "none";
    }
}

// Clic sur le fond sombre : fermeture
document.addEventListener("click", function (e) {
    if (e.target.classList.contains("modal")) {
        e.target.style.display = "none";
    }
});

// Touche Échap : fermeture
document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") {
        document.querySelectorAll(".modal").forEach(function (m) {
            m.style.display = "none";
        });
    }
});
