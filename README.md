# Gestion des frais de déplacement

Application web (PHP / MySQL) permettant aux employés de déclarer leurs frais de déplacement, aux managers de les valider, et à l'administrateur de gérer les utilisateurs, les catégories et les rapports.

## Fonctionnalités

- **Utilisateurs** : inscription, connexion, déconnexion, profil
- **Missions** : créer, modifier, supprimer, consulter (destination, dates, objectif)
- **Frais** : déclarer, modifier, supprimer, historique (transport, hébergement, restauration, autres)
- **Justificatifs** : envoi, consultation et téléchargement des factures (PDF, JPG, PNG)
- **Validation** : validation ou refus par le manager, commentaire, statuts (en attente, validé, refusé, remboursé)
- **Administration** : gestion des utilisateurs et des catégories de frais
- **Rapports** : frais par employé, statistiques de dépenses, graphiques

## Technologies

PHP (PDO), MySQL / MariaDB, HTML, CSS, JavaScript, Chart.js

## Installation (XAMPP)

1. Démarrer **Apache** et **MySQL** dans le XAMPP Control Panel.
2. Copier le projet dans `C:\xampp\htdocs\` et **nommer le dossier `frais_deplacement`** (avec un tiret bas).
3. Ouvrir phpMyAdmin (`http://localhost/phpmyadmin`), onglet **Importer**, puis choisir `database.sql`.
4. Vérifier les paramètres de connexion dans `config/db.php`. **Le port est réglé sur 3307** ; si MySQL utilise le port habituel, remplacer par `3306` :
   ```php
   define('DB_PORT', '3306');
   ```
5. Ouvrir `http://localhost/frais_deplacement/`.

## Comptes de test

Mot de passe de tous les comptes : `password`

| Rôle | Email |
|---|---|
| Administrateur | admin@frais.test |
| Manager | manager@frais.test |
| Employé | youssef@frais.test |
| Employé | salma@frais.test |

## Structure du projet

```
admin/      pages de l'administrateur (utilisateurs, catégories, rapports)
manager/    pages du manager (frais de l'équipe, validation)
employe/    pages de l'employé (missions, frais, justificatifs)
auth/       connexion, inscription, profil
includes/   fonctions communes, en-tête et pied de page
config/     connexion à la base de données
assets/     CSS et JavaScript
uploads/    justificatifs envoyés (accès direct interdit)
database.sql  création de la base et données de test
```

## Sécurité

Mots de passe hachés (`password_hash`), requêtes préparées (PDO), protection CSRF, contrôle des rôles sur chaque page, vérification du type et de la taille des fichiers envoyés.
