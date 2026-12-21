# jeedom-vennu

Plugin Jeedom « Vennu » : relie une box [Jeedom](https://www.jeedom.com) à [Vennu](https://vennu.app), le site de réservation de salles pour associations. Chaque salle d'un lieu devient un équipement Jeedom (occupée, minutes avant la prochaine réservation…), par exemple pour préchauffer une salle avant une réservation.

- Documentation (français) : [docs/fr_FR/index.md](docs/fr_FR/index.md)
- Documentation (English): [docs/en_US/index.md](docs/en_US/index.md)
- Licence : AGPL-3.0

## Pour les développeurs

- `core/class/vennuSchedule.class.php` : calcul des valeurs, sans dépendance à Jeedom ; tests : `php tests/schedule_test.php`.
- `core/class/vennu.class.php` : équipements, commandes, lecture de Vennu (`cron5`) et calcul (`cron`).
- Adresse lue : `GET <adresse de Vennu>/api/vennu/home/v1/schedule`, en-tête `Authorization: Bearer <clé du lieu>`.
