# Trousse à outils

Application web installable (téléphone, tablette, ordinateur) pour les enseignants :
plans de classe (à partir de l'emploi du temps et des listes d'élèves Pronote), correction de copies,
agenda, calendrier, tirage au sort, aléa (pièce / dé), horloge, timer, scan de pages en PDF, scanner de QR code, lien vers l'intranet de l'académie d'Amiens.

Adresse : https://wagnez.alwaysdata.net/trousse/

## Données et synchronisation

- Les données restent sur l'appareil. Ce dépôt ne contient que le code.
- Synchronisation facultative entre appareils par **code personnel** (Configuration > Sauvegarde) :
  les données sont chiffrées sur l'appareil (AES-GCM, clé dérivée du code) avant l'envoi ;
  le serveur (`sync.php`) ne stocke que des blocs illisibles, rangés hors du dossier du site.
- Un appareil se relie aussi en affichant un QR code à scanner avec un téléphone déjà synchronisé (code transmis chiffré, ECDH + AES-GCM).
  Sur un ordinateur partagé, une session temporaire ne garde rien après la fermeture de l'onglet ou 2 h sans activité.
- Chaque personne crée son propre code : ses données sont séparées de celles des autres.

## Hébergement (alwaysdata)

- Dépôt cloné dans `~/trousse`, racine du site : `/trousse/`, mis à jour par une tâche planifiée `git pull`.
- Les blocs synchronisés sont dans `~/trousse-data/`.

Bibliothèques et police incluses : jsQR (Apache 2.0), qrcode-generator (MIT), Plus Jakarta Sans (SIL Open Font License 1.1), icônes Phosphor (MIT).
