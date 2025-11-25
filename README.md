### Exemple Slim 4 + JWT + Upload chiffré (SQLite)

Ce projet est un exemple complet d’API REST en PHP (Slim 4) qui montre comment :
- exposer des endpoints d’authentification avec JWT (login/register),
- protéger des routes par un middleware JWT,
- téléverser des fichiers, les chiffrer en AES‑256‑GCM, les lister, les télécharger et les supprimer,
- persister les métadonnées en SQLite via Medoo,
- configurer le routage derrière Apache avec `.htaccess` et gérer un sous-répertoire via `BASE_PATH`.

Il est prêt à l’emploi pour un environnement local type Laragon/XAMPP/WAMP sur Windows, mais fonctionne également sur d’autres plateformes avec PHP 8+ et Apache/Nginx configurés.

---

### Sommaire
- Objectifs du projet
- Stack / technologies utilisées
- Architecture rapide du code
- Prérequis
- Installation et configuration
  - Création du fichier `.env`
  - Génération des clés (JWT et chiffrement fichiers)
  - Dossiers et droits
- Lancement de l’application
- Endpoints de l’API et exemples d’appels (cURL)
- Tests avec Postman (pas à pas)
- Rôles et autorisations (admin vs utilisateur)
- Déploiement et configuration Apache/Nginx
- Dépannage (erreurs fréquentes)

---

### Objectifs du projet

Fournir un exemple clair et minimaliste d’API sécurisée qui couvre un flux d’authentification JWT et une fonctionnalité métier concrète (upload de fichiers chiffrés). L’objectif est pédagogique : montrer les bonnes pratiques de base (séparation des couches, middleware JWT, configuration via `.env`, gestion d’un sous-répertoire, gestion des erreurs, etc.).

---

### Stack / technologies utilisées

- PHP 8+ (langage)
- Slim 4 (micro‑framework HTTP)
  - `slim/slim`
  - `slim/psr7` (implémentation PSR‑7)
- Container d’injection de dépendances : `php-di/php-di`
- JWT : `firebase/php-jwt` (signature HS256)
- Base de données : SQLite via `catfan/medoo`
- Variables d’environnement : `vlucas/phpdotenv`
- Chiffrement de fichiers : OpenSSL (AES‑256‑GCM) via un service `Crypto`
- Serveur web : Apache (avec `.htaccess` pour réécriture d’URL et passage de l’en‑tête Authorization)

Finalités :
- Slim 4 pour déclarer les routes et le middleware.
- PHP‑DI pour instancier services/controllers avec configuration.
- Firebase PHP‑JWT pour générer/vérifier les tokens de session côté API.
- Medoo pour interagir simplement avec SQLite (users, files).
- Dotenv pour stocker les secrets/configs hors code.
- OpenSSL (AES‑256‑GCM) pour chiffrer/dechiffrer les contenus des fichiers au repos.

---

### Architecture rapide du code

Répertoires clés :
- `public/index.php` : front controller qui démarre l’app Slim (via `Bootstrap`).
- `src/Bootstrap.php` : création du container, chargement `.env`, middlewares, base path, enregistrement des routes.
- `src/Routes.php` : définition des endpoints (auth, fichiers, users) + group protégé JWT.
- `src/Controllers/` :
  - `AuthController` : `POST /api/register`, `POST /api/login` (génère le JWT).
  - `FileController` : upload/list/download/delete des fichiers chiffrés.
  - `UsersController` : opérations user (ici, suppression par admin) si présent.
- `src/Middleware/JwtMiddleware.php` : vérifie l’en‑tête `Authorization: Bearer <token>` et attache `user_id`, `is_admin` à la requête.
- `src/Services/` :
  - `Database` : bootstrap SQLite + migrations (tables `users`, `files`).
  - `Crypto` : chiffrement/déchiffrement AES‑256‑GCM avec clé 32 octets.
- `storage/` : contient `database.sqlite` (créé automatiquement) et données liées.
- `uploads/` : stockage des blobs chiffrés des fichiers.
- `.htaccess` (racine) : redirection vers `public/` et conservation de l’en‑tête Authorization.

---

### Prérequis

- PHP 8.1+ avec extensions courantes (openssl, pdo_sqlite).
- Composer
- Apache (recommandé) ou Nginx
- En local Windows : Laragon/XAMPP/WAMP simplifie l’environnement.

---

### Installation et configuration

1) Récupérez le projet dans un dossier servi par votre stack (ex : `C:\laragon\www\Exemple-SLIM-JWT`).

2) Installez les dépendances Composer :
```
composer install
```

3) Créez votre fichier `.env` à la racine (copiez puis adaptez l’exemple ci‑dessous) :
```
APP_DEBUG=true

# JWT
JWT_SECRET=mettez_un_secret_long_et_aleatoire
JWT_ISSUER=http://localhost/Exemple-SLIM-JWT
JWT_EXPIRE_MIN=60

# SQLite
DB_PATH=storage/database.sqlite

# Clé de chiffrement fichiers (base64 d’une clé de 32 octets)
FILE_ENCRYPTION_KEY_BASE64=REmplacez_par_votre_cle_base64

# Si l’app est servie dans un sous-répertoire, indiquez-le (ex : /Exemple-SLIM-JWT)
BASE_PATH=/Exemple-SLIM-JWT
```

4) Générez les clés/secrets
- Clé JWT : `JWT_SECRET` peut être une chaîne aléatoire longue (32+ caractères).
- Clé de chiffrement fichiers (32 octets en base64) :
  - Linux/macOS :
    ```
    openssl rand -base64 32
    ```
  - Windows PowerShell :
    ```powershell
    [Convert]::ToBase64String((1..32 | % { Get-Random -Max 256 }))
    ```
  - Ou via un snippet PHP :
    ```php
    <?php echo base64_encode(random_bytes(32));
    ```

5) Vérifiez les dossiers
- `storage/` et `uploads/` doivent être accessibles en écriture par PHP.
- Le fichier SQLite `storage/database.sqlite` sera créé automatiquement au démarrage si absent.

---

### Lancement de l’application

Avec Apache (Laragon/XAMPP), pointez votre VirtualHost sur la racine du projet. Le `.htaccess` à la racine redirige vers `public/index.php` et préserve l’en‑tête Authorization.

Base URL typique en local :
- `http://localhost/Exemple-SLIM-JWT` (si servi dans un sous-répertoire)
- `http://localhost` (si c’est le DocumentRoot du vhost)

Endpoint de santé :
- `GET /` → `{ "status": "ok" }`

---

### Endpoints de l’API (exemples cURL)

Base path supposé : `http://localhost/Exemple-SLIM-JWT`

- Santé
  - `GET /`:
    ```bash
    curl -i http://localhost/Exemple-SLIM-JWT/
    ```

- Authentification
  - `POST /api/register` (body JSON : `email`, `password`)
    ```bash
    curl -X POST http://localhost/Exemple-SLIM-JWT/api/register \
      -H "Content-Type: application/json" \
      -d '{"email":"admin@example.com","password":"Secret123!"}'
    ```
  - `POST /api/login` (retourne `token`, `expires_at`, `is_admin`)
    ```bash
    TOKEN=$(curl -s -X POST http://localhost/Exemple-SLIM-JWT/api/login \
      -H "Content-Type: application/json" \
      -d '{"email":"admin@example.com","password":"Secret123!"}' | jq -r .token)
    echo $TOKEN
    ```

- Fichiers (toutes ces routes nécessitent `Authorization: Bearer <token>`) 
  - `POST /api/upload` (multipart : champ `file`)
    ```bash
    curl -X POST http://localhost/Exemple-SLIM-JWT/api/upload \
      -H "Authorization: Bearer $TOKEN" \
      -F "file=@./monfichier.pdf"
    ```
  - `GET /api/files` (liste)
    ```bash
    curl -H "Authorization: Bearer $TOKEN" \
      http://localhost/Exemple-SLIM-JWT/api/files
    ```
  - `GET /api/files/{id}/download` (téléchargement)
    ```bash
    curl -L -H "Authorization: Bearer $TOKEN" \
      http://localhost/Exemple-SLIM-JWT/api/files/1/download -o sortie.bin
    ```
  - `DELETE /api/files/{id}`
    ```bash
    curl -X DELETE -H "Authorization: Bearer $TOKEN" \
      http://localhost/Exemple-SLIM-JWT/api/files/1 -i
    ```

- Utilisateurs
  - `DELETE /api/users/{id}` (réservé admin)

Notes :
- Le premier compte créé via `/api/register` devient automatiquement admin (`is_admin=true`).
- Un admin voit tous les fichiers dans `GET /api/files` et peut supprimer n’importe quel fichier.
- Un utilisateur non‑admin ne voit et ne manipule que ses propres fichiers.

---

### Tests avec Postman (pas à pas)

1) Créez une Collection « Exemple‑SLIM‑JWT » et définissez une variable d’environnement `baseUrl`, par ex :
   - `baseUrl = http://localhost/Exemple-SLIM-JWT`

2) Requête Register
   - Méthode : POST
   - URL : `{{baseUrl}}/api/register`
   - Body : raw JSON
     ```json
     { "email": "admin@example.com", "password": "Secret123!" }
     ```

3) Requête Login
   - Méthode : POST
   - URL : `{{baseUrl}}/api/login`
   - Body : raw JSON
     ```json
     { "email": "admin@example.com", "password": "Secret123!" }
     ```
   - Récupérez `token` dans la réponse et stockez‑le (manuellement ou via un test Postman) dans une variable `token`.

4) Requêtes protégées
   - Onglet Authorization : Type « Bearer Token » → renseignez `{{token}}`.
   - Upload (multipart)
     - POST `{{baseUrl}}/api/upload`
     - Body → form‑data → key `file` (type « File »), choisissez un fichier local.
   - List
     - GET `{{baseUrl}}/api/files`
   - Download
     - GET `{{baseUrl}}/api/files/ID/download`
   - Delete
     - DELETE `{{baseUrl}}/api/files/ID`

Astuce : Si l’en‑tête `Authorization` ne passe pas jusqu’à PHP (401), voir la section Dépannage ci‑dessous.

---

### Rôles et autorisations

- Le premier utilisateur créé devient admin (`is_admin = true`).
- Admin :
  - Liste tous les fichiers (`GET /api/files`).
  - Peut supprimer n’importe quel fichier (`DELETE /api/files/{id}`).
- Utilisateur standard :
  - Liste uniquement ses fichiers.
  - Peut télécharger/supprimer uniquement ses fichiers.

Les contrôles sont réalisés dans `JwtMiddleware` (attribution des claims) et dans `FileController` (vérifications d’ownership et rôle).

---

### Déploiement et configuration serveur

Apache
- Le fichier `.htaccess` (à la racine) :
  - Route tout vers `public/index.php`.
  - Préserve l’en‑tête `Authorization` (indispensable pour les tokens Bearer) via `RewriteRule` + `SetEnvIf`.
- Si votre app est dans un sous‑dossier (ex : `/Exemple-SLIM-JWT`), définissez `BASE_PATH=/Exemple-SLIM-JWT` dans `.env`. `Bootstrap` tentera aussi une auto‑détection.

Nginx (exemple indicatif) :
```
location /Exemple-SLIM-JWT/ {
    try_files $uri $uri/ /Exemple-SLIM-JWT/public/index.php?$query_string;
    proxy_set_header Authorization $http_authorization; # si passage via proxy
}
```

---

### Dépannage (erreurs fréquentes)

- 401 Unauthorized sur routes protégées
  - Vérifiez que vous envoyez `Authorization: Bearer <token>`.
  - Sur Apache CGI/FastCGI : certains environnements suppriment `Authorization`. Le `.htaccess` inclus tente plusieurs méthodes pour le conserver. Redémarrez Apache si besoin.

- « FILE_ENCRYPTION_KEY_BASE64 is not set/invalid »
  - Générez une clé base64 de 32 octets et renseignez `FILE_ENCRYPTION_KEY_BASE64` dans `.env`.

- Problèmes de chemin (404) en sous‑répertoire
  - Vérifiez `BASE_PATH` dans `.env` et redémarrez. `Bootstrap` peut l’auto‑détecter depuis `SCRIPT_NAME`.

- Base de données
  - Assurez‑vous que `storage/` est accessible en écriture.
  - Le fichier SQLite est créé au premier démarrage. Les migrations simples sont exécutées dans `Database::migrate()`.

- « Slim Application Error » avec `APP_DEBUG=false`
  - Passez `APP_DEBUG=true` temporairement pour voir l’erreur côté serveur (à n’utiliser qu’en local).

---

### Sécurité (rappels)

- Changez le `JWT_SECRET` en production et gardez‑le hors du dépôt.
- Régénérez la clé de chiffrement fichiers pour chaque environnement, ne la partagez pas.
- Utilisez HTTPS en production pour protéger les en‑têtes et tokens.
- Réglez la durée d’expiration `JWT_EXPIRE_MIN` selon votre politique.

---

### Licence

Exemple pédagogique. Utilisable et modifiable librement pour vos besoins internes.
