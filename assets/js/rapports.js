// assets/js/rapports.js
// Dessine les graphiques de la page des rapports avec Chart.js.
// Chaque <canvas data-graphique="..."> contient ses données dans des attributs data-* :
//   data-graphique : "camembert" (doughnut) ou "barres" (bar)
//   data-labels / data-valeurs / data-couleurs : tableaux JSON ; data-devise : "DH"

document.addEventListener('DOMContentLoaded', function () {

    // Typographie et couleurs du thème pour tous les graphiques
    if (typeof Chart !== 'undefined') {
        Chart.defaults.font.family = "'Manrope', system-ui, sans-serif";
        Chart.defaults.color = '#4d4743';
    }

    // Si Chart.js n'a pas pu être chargé (pas de connexion internet), on s'arrête
    if (typeof Chart === 'undefined') {
        return;
    }

    // Palette utilisée quand aucune couleur n'est fournie
    const palette = ['#6b1f33', '#b79f78', '#8c857e', '#a8485c', '#dccbae', '#4d4743', '#c9a0a9', '#56745a'];

    document.querySelectorAll('canvas[data-graphique]').forEach(function (canvas) {
        const type    = canvas.dataset.graphique;
        const devise  = canvas.dataset.devise || '';
        const labels  = JSON.parse(canvas.dataset.labels);
        const valeurs = JSON.parse(canvas.dataset.valeurs);
        let couleurs  = JSON.parse(canvas.dataset.couleurs);

        // Pas de couleurs fournies : on utilise la palette (répétée si besoin)
        if (!couleurs.length) {
            couleurs = labels.map(function (_, i) { return palette[i % palette.length]; });
        }

        // Format des montants dans les infobulles : 1 234,50 DH
        function formaterMontant(valeur) {
            return Number(valeur).toLocaleString('fr-FR', {
                minimumFractionDigits: 2, maximumFractionDigits: 2
            }) + ' ' + devise;
        }

        const estCamembert = (type === 'camembert');

        new Chart(canvas, {
            type: estCamembert ? 'doughnut' : 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Montant',
                    data: valeurs,
                    backgroundColor: couleurs,
                    borderColor: '#fbf8f3',
                    borderWidth: estCamembert ? 3 : 0,
                    borderRadius: estCamembert ? 0 : 8
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,   // la hauteur est fixée par .zone-graphique (CSS)
                plugins: {
                    // Légende utile pour le camembert, inutile pour les barres
                    legend: { display: estCamembert, position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            label: function (contexte) {
                                // Camembert : valeur dans contexte.parsed ; barres : dans contexte.parsed.y
                                const valeur = estCamembert ? contexte.parsed : contexte.parsed.y;
                                return ' ' + formaterMontant(valeur);
                            }
                        }
                    }
                },
                // Les axes n'existent que pour les barres
                scales: estCamembert ? {} : { y: { beginAtZero: true } }
            }
        });
    });
});