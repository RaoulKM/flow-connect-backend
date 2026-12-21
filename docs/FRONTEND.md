# Intégration frontend Flow Connect — API v1

## Connexion
Toutes les URL commencent par /api/v1. Envoyer Accept: application/json, X-Locale: fr/en, Authorization: Bearer token (sauf routes publiques et webhook, terminal avec son propre jeton). Les retours JSON sont `{success:true,message,data}` ou `{success:false,error:{code,message,fields}}`. Les fichiers sont des réponses binaires ; erreurs toujours JSON. CORS autorise les origines configurées dans FLOW_CORS_ORIGINS. Utiliser une URL réseau adaptée pour Android/iOS, ne pas utiliser localhost dans un appareil physique.

- Public : /plans, /contact ; /auth/register crée entreprise + administrateur.
- Employé : /auth/flow/identify, puis /auth/flow/activate ou /auth/flow/login pour un compte actif. Le code reste permanent, sauf rotation exceptionnelle par admin. Le jeton de session (12 h) est distinct du code ; stocker dans Keychain/Keystore. /auth/refresh effectue une rotation ; /auth/logout révoque. /me expose le profil ; /me/locale change les préférences.
- Employeur/RH : /auth/login, mot de passe et OTP si MFA activée. /company/roles et permissions pour l'employeur administrateur. Les permissions RH viennent du login. Les URL RH restent sous /company/ pour la compatibilité, mais code et routes sont dans le dossier HR / hr/.
- Terminal : jeton spécifique en Authorization Bearer. /terminal/current renvoie payload / TTL ; /terminal/image renvoie PNG, rafraîchir à l'échéance. Ne jamais utiliser le code de connexion d'un membre pour le terminal.
- Super-admin : /auth/login, routes /admin/… ; aucune donnée RH détaillée accessible dans les listes globales.

## Scans
POST /employee/attendance/scans avec `payload`, `idempotency_key=UUID`. Le système choisit seul arrivée ou départ ; `kind=IN|OUT` reste accepté mais facultatif. GET /employee/attendance/next renvoie `kind` (IN, OUT, ou null si la journée est finie) et `reminders` ({ref, at, message}, 7 jours) à programmer sur le téléphone, et `position` (vrai si un site de l'employé vérifie la position). Dans ce cas, joindre au scan `position: {latitude, longitude, accuracy}`. Erreurs : POSITION_REQUIRED, POSITION_IMPRECISE, TOO_FAR. Un site vérifie la position dès que `latitude` et `longitude` sont renseignées (`radius_m` : 50 à 5000, 100 par défaut) ; seule la distance est conservée. Générer un UUID par intention, le conserver au retry réseau. Afficher succès seulement après réponse HTTP correcte. QR statique stable ; QR dynamique rotation serveur par fenêtre de 30 s. Un QR photographié peut être partagé : ce n'est pas une preuve de présence absolue.

## RH
Horaires : POST /company/schedule/templates avec slots (weekday 1–7, start/end HH:mm, break_minutes). Plusieurs slots dans un même jour possibles, sans chevauchement. Affectations MEMBER > DEPARTMENT > CATEGORY > ORG. La version du modèle est immuable ; terminer une affectation puis créer la suivante. Le jour de présence conserve le snapshot. Les exceptions datées WORK ou OFF concernent un employé.
Les horaires nocturnes et les arrivées fractionnées sont prises en charge au niveau de la journée ; valider les politiques de durée maximale, multi-sites et pause réelle au pilote.

## Fichiers
POST /company/exports (format csv/xlsx/pdf) retourne un ID et une URL ; GET /company/exports/{id} nécessite toujours Bearer. POST /company/export-jobs crée une tâche, GET /company/export-jobs/{id} retourne statut PENDING/RUNNING/READY/FAILED/EXPIRED. Polling raisonnable (2–5 s). Lancer le scheduler / worker local. GET /company/imports/employees/template retourne un XLSX ; POST /company/imports/employees multipart file (CSV/XLSX). Import atomique, 500 lignes max, export 10 000 lignes actuellement, y compris jobs.

## Prestataires
Les invitations MANUAL rendent le code au responsable autorisé ; EMAIL/SMS/WHATSAPP sont mises en file durable. Statuts QUEUED, SENT, DELIVERED, FAILED et SIMULATED uniquement en démo. Le worker récupère le code chiffré, ne le met pas dans le job. En production, SMTP réel / un adaptateur fournisseur HTTPS pour SMS et WhatsApp nécessite une configuration.
Abonnement : essai de 14 jours, puis un mois par paiement, 7 jours de grâce, puis ajouts, exports et QR dynamique bloqués (durées et limites dans config/flow.php). GET /company/subscription renvoie toujours un objet : state TRIAL/ACTIVE/GRACE/EXPIRED, plan_snapshot, end_at, blocked_at, credit, next, usage.
Codes promo : créés dans /admin/promos (pourcentage, offre, fin, nombre d’utilisations). POST /company/billing/promo {plan_id, code} vérifie un code ; le checkout accepte promo. Une utilisation par entreprise, comptée au paiement. Une promo visible est jointe à chaque offre par GET /plans (promos.month et promos.year). Période : checkout et billing/promo acceptent period month ou year ; plans.price_year_minor vide vaut douze fois le prix mensuel.
Le checkout crée une intention, jamais une souscription payée côté client. En mode démo il renvoie mode DEMO, aucun paiement réel. Le prestataire doit confirmer un webhook signé. Les paramètres/URLs/secret sont à renseigner avant production.
