# Vérification V1.0 — résultats réels
Environnement isolé local, PHP 8.4.28, dépendances Composer installées et verrouillées, Laravel 12, SQLite, données exclusivement fictives.
- Migration initiale et migration d'extension : exécutées avec succès (35 tables).
- Inventaire runtime route:list : 94 routes API.
- PHP lint natif : 75 fichiers PHP, aucune erreur de syntaxe.
- PHPUnit : 9 tests / 59 assertions, 0 échec. Inclut code permanent et rotation, isolation, erreur bilingue, outbox simulation, paiement webhook signé et idempotent, génération asynchrone XLSX, import XLSX, image QR PNG avec logo, horaire fractionné.
- Newman (collection Postman) : 78 requêtes / 170 assertions, 0 échec, exécution finale complète sur serveur Laravel après réorganisation des contrôleurs, routes et services. Voir docs/test-results.json, rapport anonymisé sans jetons ni codes.
- Composer validate : valide (avertissement licence non spécifiée).
- Non vérifiés : migrations PostgreSQL dans un serveur PostgreSQL réel (FK composites spécifiques au driver), intégrations réelles chez prestataires externes et tests de charge/production. Voir limites README.
