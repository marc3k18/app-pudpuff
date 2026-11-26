<?php
declare(strict_types=1);
// Journal des changements de Pu d'Puff!. La première entrée donne APP_VERSION; le CACHE de public/sw.js doit contenir pudpuff-v suivi de cette version.

const APP_VERSION = '1.0.1';

const CHANGEMENTS = [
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
