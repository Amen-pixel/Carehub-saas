# CareHub — SaaS multi-tenant de gestion de clinique

**▶️ Démo en ligne : https://carehub-web.onrender.com** (compte démo en un clic sur la page de connexion)
API : https://carehub-api-kf4d.onrender.com/api/v1/health

## Aperçu

Application en **modes clair et sombre** (bascule ☀/☾ dans l'interface, pilotée
par `next-themes` et les variables CSS du design system 60-30-10) :

| Mode clair | Mode sombre |
| :---: | :---: |
| <img src="docs/screenshots/dashboard-light.png" alt="Tableau de bord CareHub en mode clair : statistiques, rendez-vous du jour, reste à recouvrer, équipe et ajout de membre" width="440"> | <img src="docs/screenshots/dashboard-dark.png" alt="Tableau de bord CareHub en mode sombre : statistiques, rendez-vous du jour, reste à recouvrer, équipe et ajout de membre" width="440"> |

| Accueil — mode clair | Accueil — mode sombre |
| :---: | :---: |
| <img src="docs/screenshots/landing-light.png" alt="Page de présentation CareHub en mode clair" width="440"> | <img src="docs/screenshots/landing-dark.png" alt="Page de présentation CareHub en mode sombre" width="440"> |

La page publique présente toutes les fonctionnalités avant connexion ; la démo
complète (patients, rendez-vous, facturation et paiements simulés) est
accessible en un clic depuis cette page.

**Application installable (PWA)** : sur téléphone comme sur ordinateur
(Chrome, Edge, Brave), CareHub peut être installé comme une vraie application —
icône sur l'écran d'accueil / le bureau, lancement plein écran sans barre
d'adresse, sans téléchargement du Play Store. Le bouton « Installer CareHub »
de la page de connexion déclenche l'installation quand le navigateur la
propose ; sur iPhone/iPad, *Partager → « Sur l'écran d'accueil »*. Le service
worker ne met jamais en cache les données des patients (API et pages
connectées restent toujours en réseau).

Plateforme **SaaS B2B multi-tenant** permettant à chaque clinique ou cabinet
médical de créer son espace isolé pour gérer ses patients, ses rendez-vous,
sa facturation et ses paiements locaux (Mobile Money).

## Architecture

```
carehub-saas/
├── docker-compose.yml      # 1 commande : db + backend + frontend
├── frontend/               # Next.js 14 + TypeScript (port 3000)
├── backend/                # Laravel 12 + PostgreSQL (port 8000)
│   └── app/
│       ├── Http/Middleware/  # Auth JWT (cookie HttpOnly)
│       ├── Support/          # TokenService (rotation), Roles (RBAC)
│       └── Http/Controllers/Api/V1/
└── .github/workflows/      # CI : tests backend + build frontend
```

| Service | Stack | Rôle |
| --- | --- | --- |
| `db` | PostgreSQL 16 | Base de données (volume Docker) |
| `backend` | Laravel 12 / PHP 8.4 | API REST `/api/v1`, auth JWT, RBAC, multi-tenancy |
| `frontend` | Next.js 14 / TypeScript | Interface (login, inscription, dashboard) |

## Démarrage rapide (Docker)

Prérequis : Docker + Docker Compose.

```bash
docker compose up --build
```

- Frontend : http://localhost:3000
- API : http://localhost:8000/api/v1/health

Les migrations et le seed de démonstration s'exécutent automatiquement au
premier démarrage du backend.

### Comptes de démonstration

| Rôle | Email | Mot de passe |
| --- | --- | --- |
| Administrateur | `admin@carehub.demo` | `Demo1234!` |
| Manager | `manager@carehub.demo` | `Demo1234!` |
| Secrétaire | `secretary@carehub.demo` | `Demo1234!` |
| Praticien | `practitioner@carehub.demo` | `Demo1234!` |

Ou **créez votre propre clinique** via « Créer ma clinique » sur la page de
connexion : une organisation isolée et un compte admin sont créés
automatiquement.

## Phase A (terminée) — socle technique

- **Multi-tenancy** : table `organizations`, `organization_id` sur les
  utilisateurs et (phases suivantes) toutes les données métier ; chaque
  requête est filtrée par organisation (tests d'isolation inclus)
- **RBAC** : rôles `platform_admin`, `admin`, `manager`, `secretary`,
  `practitioner` avec matrice de permissions centralisée (`App\Support\Roles`)
- **Authentification moderne** :
  - JWT d'accès HS256 (15 min) en cookie **HttpOnly**
  - Refresh token opaque rotatif (30 jours), SHA-256 stocké en base,
    cookie HttpOnly scopé `/api/v1/auth`
  - **Détection de réutilisation** : si un ancien refresh token est
    réutilisé, toutes les sessions de l'utilisateur sont révoquées
- **Docker Compose** : une commande lance les 3 services

### Phase B — Patients & rendez-vous

Dossiers patients (recherche, CRUD tenant-scopé), agenda filtré par
date/praticien/statut, **anti-chevauchement** praticien/patient, workflow de
statuts (`scheduled → confirmed → completed`, `no_show`, annulation conservant
l'historique), statistiques dashboard scopées tenant.

### Phase C — Facturation & paiements

Factures multi-lignes numérotées par organisation (montants en FCFA),
encaissements partiels/totaux via une interface prestataire commune —
**démo simulée** intégrée, **FedaPay** (page hébergée) et **KKiaPay**
(vérification serveur) branchables avec des clés sandbox — **webhooks signés**
(HMAC), **idempotents** et journalisés, **reçus PDF** générés côté serveur.
- **Tests** : 24 tests PHPUnit (auth, rotation, isolation, RBAC, patients,
  rendez-vous, factures, webhooks) — voir ci-dessous

## Tests

Backend (PHPUnit, SQLite en mémoire) :

```bash
docker compose run --rm --entrypoint sh backend -c \
  "APP_ENV=testing APP_KEY=base64:VOTRE_CLE JWT_SECRET=secret-de-test DB_CONNECTION=sqlite DB_DATABASE=:memory: SESSION_DRIVER=array CACHE_STORE=array php artisan test"
```

Frontend :

```bash
cd frontend && npm run build
```

La CI GitHub Actions (`.github/workflows/ci.yml`) rejoue ces vérifications
à chaque push.

## Roadmap

- [x] **Phase A** — Docker, auth JWT + refresh HttpOnly, multi-tenancy, RBAC, dashboard
- [x] **Phase B** — Patients, praticiens, rendez-vous (agenda, statuts)
- [x] **Phase C** — Factures, paiements FedaPay/KKiaPay (webhooks signés et
      idempotents), reçus PDF. Mode démo simulé par défaut ; brancher vos
      propres clés **sandbox** via `FEDAPAY_*` / `KKIAPAY_*` dans `backend/.env`
      (voir `backend/.env.example`), puis valider avec les formats réels des
      prestataires avant la production.
- [x] **Phase D** — Déploiement en ligne (Render, blueprint `render.yaml`) avec
      compte de démonstration en un clic ; CI GitHub Actions verte à chaque push

## Sécurité — notes

- Les tokens ne sont **jamais** renvoyés dans le corps JSON : uniquement en
  cookies `HttpOnly` (`Secure` activable via `AUTH_COOKIE_SECURE=true` en production).
- `backend/.env` (secrets, mot de passe BDD) n'est jamais commité ; voir
  `backend/.env.example`.
- Le seed de démonstration (`CAREHUB_SEED_DEMO=true`) est destiné au dev local :
  le désactiver en production.

## Variables d'environnement

Voir `backend/.env.example` (Laravel) et `.env.example` à la racine
(paramètres Compose : noms d'accès PostgreSQL, URL publique du frontend).
