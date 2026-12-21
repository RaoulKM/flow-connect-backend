# Flow Connect — Backend Laravel V1.0 (cible intégration frontend)

Révision de la V0.1 avec Laravel, API /api/v1, React Native et back-offices web. Les routes historiques sont conservées. Les modules RH sont isolés des contrôleurs entreprise ; les rôles ont leurs propres répertoires de routes, appelés depuis api.php via index.php.

## Installation Windows (PowerShell)
PHP 8.4 conseillé (le verrou Composer fourni a été résolu et testé sous PHP 8.4), Composer 2, PostgreSQL en production ; SQLite facultatif pour développement et tests. Extensions PHP : PDO, pdo_pgsql, pdo_sqlite pour tests, GD, mbstring, XML, zip, openssl, fileinfo, curl.
```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```
Connexion Google (facultatif) : dans console.cloud.google.com, créer un ID client OAuth « Application Web », ajouter les origines JavaScript autorisées (http://localhost, http://localhost:5173, puis le domaine du site en https), et mettre cet ID dans GOOGLE_CLIENT_ID (backend) et VITE_GOOGLE_CLIENT_ID (site). Aucun secret client n'est nécessaire.

Renseigner FLOW_HMAC_KEY avec la valeur générée et DB_* pour PostgreSQL. Utiliser une base neuve (ou sauvegarder et migrer une base existante). Pour le développement SQLite : créer database/database.sqlite et mettre DB_CONNECTION=sqlite, DB_DATABASE au chemin absolu.
En local, FLOW_DEMO=true, FLOW_INVITATION_DELIVERY=demo ; le seed crée un administrateur de démonstration et une offre fictive. Ne jamais activer FLOW_DEMO ni reprendre les secrets fictifs en production.
```powershell
php artisan migrate --seed
php artisan route:list --path=api
php artisan serve
```
Autre terminal : `php artisan schedule:work` pour traiter les notifications sortantes et les exports, ou commandes `php artisan flow:deliver`, `php artisan flow:export-jobs`, `php artisan flow:close-day YYYY-MM-DD`, `php artisan flow:purge-exports`, `php artisan flow:billing-reminders`, `php artisan flow:reminders` (rappels de pointage, chaque minute).
Production : servir public/ derrière HTTPS ; configurer un cache partagé, la sauvegarde, l'observabilité et cron `php artisan schedule:run` chaque minute ; créer un admin avec `php artisan flow:create-admin admin@votre-domaine`.

## Organisation par rôle et lot
```text
app/Http/Controllers/
  Auth/                  AuthController, SecurityController
  Company/               Organization, Access, QR, Billing
  HR/                    Employee, Schedule, Report, Correction, Import, ExportJob
  Employee/              Attendance, Notification
  Terminal/              Terminal
  SuperAdmin/            Admin, Platform
  PublicSite/            Public, Support
  Webhooks/              Webhook
routes/
  api.php                charge les index ci-dessous
  auth/index.php
  company/index.php      -> organisation.php, qr.php, acces.php, facturation.php
  hr/index.php           -> personnel.php, horaires.php, pointages.php, fichiers.php
  employee/index.php     -> pointage.php, notifications.php
  terminal/index.php
  super-admin/index.php  -> administration.php, saas.php, intelligence.php, plateforme.php
  public/index.php
  webhooks/index.php
  console.php            planification seulement
app/Console/Commands/    CloseDay, PurgeExports, CreateAdmin, Deliver, RunExportJobs
app/Services/
  Auth/                  AuthService, MfaService
  HR/                    ScheduleService, PermissionService, DeliveryService, AttendanceExportService
  Employee/              ScanService (règles de pointage)
  Company/               BillingService
  Terminal/              QrService
lang/fr/errors.php        codes publics et messages localisés
lang/en/errors.php
lang/fr/messages.php
lang/en/messages.php
database/migrations/      schéma et contraintes
docs/                    guide frontend, OpenAPI et inventaire réel
postman/                 collection + environnement local
tests/Feature/           tests Laravel
```
Les URLs RH restent sous /company pour ne pas casser le frontend ; accès COMPANY_ADMIN ou HR avec permissions individualisées. L'ensemble des routes est déclaré dans les fichiers par domaine, pas directement dans api.php.

## Contrat
Voir docs/FRONTEND.md et docs/openapi.json (inventaire OpenAPI initial, exemples de requêtes issus de Postman). JSON : success/message/data ou success=false/error.code/message/fields. Pagination 50 par défaut ; erreurs FR/EN sur X-Locale et Accept-Language. Les réponses fichiers sont binaires et protégées par le jeton. Ne jamais loguer les codes, jetons ou réponses manuelles d'invitation.

## Tests locaux
```powershell
composer test
npx newman run "postman/Flow Connect.postman_collection.json" -e "postman/Flow Connect.local.postman_environment.json" --delay-request 100
```
Lancer le serveur dans un terminal distinct et utiliser une base réservée au test. La suite est séquentielle et crée ses propres organisations ; en cas de relance rapide, laisser expirer les limites de débit ou vider le cache de développement. FLOW_DEMO=true et seed requis. Ne jamais exécuter sur une base de production. Pour un contrôle des jobs, exécuter le scheduler et lire le statut via API.

## Prestataires / périmètre de production
- Les intégrations SMS/WhatsApp et paiement utilisent une API adaptateur HTTPS configurable, pas un compte fournisseur inventé. Les URL/provider tokens sont nécessaires pour toute livraison réelle. SMTP réel : invitation_delivery=smtp et MAIL_*. Le contrat adaptateur est dans docs/PROVIDERS.md. Les webhooks HMAC valident timestamp, signature, référence, montant, devise et idempotence. Pas de débit réel en mode démo.
- Les identités par email peuvent avoir plusieurs appartenances employé, chacune avec un code distinct et un seul contexte de tenant par session. Les emails de login administrateur sont uniques. MFA TOTP activable, procédure de récupération administrateur et politique d'obligation à décider avant production.
- PostgreSQL possède les FK composites de rattachement ; les tests HTTP de cette livraison passent sur SQLite. RLS PostgreSQL n'est pas activée par défaut (authentification globale et accès système nécessitent des politiques séparées). Avant production, tester avec PostgreSQL, revoir RLS, transactions concurrentes et sauvegardes. Le rollback de la migration renforcée PostgreSQL nécessite une migration corrective revue.
- Les rapports et fichiers sont réels, mais le volume est borné à 10 000 lignes et le job asynchrone reprend le même plafond. L'import CSV/XLSX est atomique, jusqu'à 500 lignes ; le modèle XLSX est généré serveur. Product Intelligence fournit des agrégats d'événements et non une estimation de revenus ou un funnel de cohorte strict.
- Les règles des horaires fractionnés et nuit, fermeture automatique et absence doivent être validées avec RH sur le terrain ; prise en charge multi-sites limitée à un site par journée de présence. QR dynamique 30 s et statique n'éliminent pas les partages en temps réel. La facturation implémente intentions, abonnements et activation sur webhook ; les renouvellements automatiques du fournisseur ne sont pas implémentés. Les droits abonnements sont appliqués aux ressources principales mais restent à valider exhaustivement. La politique de rétention RH est paramétrée ; une purge automatique des données RH sensibles n'est pas activée pour éviter une suppression non validée.
- Tests de sécurité et de charge complets, fournisseurs réels, audit métier exhaustif, HTTPS et déploiement PostgreSQL restent des étapes de mise en production. Le développement frontend peut commencer sur la surface API livrée sans attendre ces intégrations réelles.
"# flow-connect-backend" 
