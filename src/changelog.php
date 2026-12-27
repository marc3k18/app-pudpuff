<?php
declare(strict_types=1);
// Pu d'Puff! changelog, shown in the app (in French). The first entry gives APP_VERSION; the CACHE name in public/sw.js must contain pudpuff-v followed by this version.

const APP_VERSION = '1.4.0';

const CHANGELOG = [
    ['1.4.0', '2026-12-27', [
        'Nouveau widget Android : ton compte du jour sur ce qui est permis, le temps depuis ta dernière, et un bouton pour en noter une sans ouvrir l\'appli.',
        'Sécurité : relie le widget à ton compte, ou coupe son accès.',
    ]],
    ['1.3.0', '2026-12-25', [
        'Une journée sans saisie ne compte plus comme un zéro : elle reste en dehors des chiffres tant que tu n\'as pas répondu.',
        'Suivi : complète plusieurs journées sans saisie d\'un coup.',
        'Ta clé d\'accès marche toujours, même quand le mot de passe est bloqué après trop d\'essais.',
        'Avant de te déconnecter, l\'appli t\'avertit si une saisie n\'a pas pu être enregistrée.',
        'Ajouter une clé d\'accès demande de confirmer que c\'est bien toi.',
        'Graphiques : les valeurs se lisent aussi en tableau.',
        'Une notification qui n\'a pas pu partir est réessayée pendant quelques minutes.',
    ]],
    ['1.2.2', '2026-12-07', [
        'Ménage du code en coulisses : rien ne change à l\'écran.',
    ]],
    ['1.2.1', '2026-11-26', [
        'Les onglets Aujourd\'hui, Suivi, Argent et Parcours sont maintenant en haut, sous le logo, comme dans Tchin.',
        'Les deux gros boutons de l\'accueil restent au bas de l\'écran, à portée de pouce.',
    ]],
    ['1.2.0', '2026-11-26', [
        'Nouveau menu en haut à droite, avec ton initiale : Notifications, Corriger une journée, Sécurité, Administration, Nouveautés et Me déconnecter.',
        'La barre du bas garde 4 onglets : Aujourd\'hui, Suivi, Argent et Parcours.',
        'Des icônes devant les titres de Suivi, Argent, Parcours et Administration, et sur quelques boutons.',
    ]],
    ['1.1.0', '2026-11-26', [
        'Nouvelle barre du bas : Aujourd\'hui, Suivi, Argent, Parcours et Plus.',
        'Accueil : ta semaine et ta cartouche en petites jauges, l\'argent du jour et de la semaine, et la liste de tes cigarettes du jour.',
        'Une cigarette notée par erreur se retire, et se rétablit d\'un tap.',
        'Le déclencheur se choisit avec des petits boutons sous le compteur, sans fenêtre qui bloque.',
        'Suivi : ta semaine, tes semaines d\'avant, tes tendances sur 30, 90 et 365 jours, et tes bons coups.',
        'Argent : ce que tu as dépensé et ton économie, par semaine et par cartouche, avec les courbes.',
        'Parcours : ton objectif, tes plans « quand, alors », les aides pour arrêter, du monde pour t\'aider, et ta préparation à l\'arrêt.',
        'Messages tirés de tes vrais chiffres, jamais pour te faire sentir coupable.',
        'Nouvelles étapes, et une carte quand tu en gagnes une.',
        'Dépassement en ambre hachuré au lieu du rouge.',
        'Thème au choix (automatique, sombre ou clair) et police plus légère.',
        'Notifications discrètes, sans chiffre sur l\'écran verrouillé, si tu veux.',
        'La déconnexion efface les données gardées sur le téléphone.',
        'Raccourci « J\'en ai fumé une » sur l\'icône de l\'appli.',
        'Plein de petites corrections de calcul et de sécurité.',
    ]],
    ['1.0.1', '2026-11-25', [
        'Nom d\'utilisateur à la connexion par mot de passe, modifiable dans Sécurité.',
    ]],
    ['1.0.0', '2026-11-25', [
        'Première version : compteur du jour, rangée de cigarettes, envies et minuteur, hors ligne.',
        'Toutes les méthodes : objectif fixe, moins une tous les N jours, paliers hebdomadaires, pourcentage par semaine, date cible, intervalle, moments à éliminer et budget de cartouche.',
        'Horaire planifié, pause, prolongation après un écart, décompte de cartouche.',
        'Argent, achats, stock, progrès, étapes, notifications et Administration complète.',
    ]],
];
