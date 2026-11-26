-- Nom d'utilisateur unique (connexion par nom et mot de passe, version 1.0.1)
ALTER TABLE comptes ADD UNIQUE KEY u_nom (nom);
