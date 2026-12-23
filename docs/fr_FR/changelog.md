# Journal des versions du plugin Vennu

# 0.4.1 (en test)

- Thermostat (Smart start) : quand une réservation est annulée ou déplacée, le démarrage anticipé programmé par le thermostat pour elle est effacé, même s'il n'y a pas d'autre évènement après ; si la chauffe anticipée a déjà commencé, les actions de fin de l'évènement sont lancées.

# 0.4.0 (23/12/2026)

- Bâtiments (avec Vennu 2.4.3 et plus) : dans un modèle d'évènement, les salles sont rangées par bâtiment et on peut cocher un bâtiment entier ; une salle ajoutée plus tard au bâtiment suit toute seule.

# 0.3.0 (22/12/2026)

- Modèles d'évènement : case « Un seul évènement par jour » (de la première à la dernière réservation de la journée).
- Fin qui s'adapte à la suite : actions de fin s'il y a encore une réservation le jour même ou le lendemain (par exemple Éco), et après un nombre de jours sans réservation (par exemple Hors gel) ; sinon, actions de fin ordinaires (par exemple Absent).

# 0.2.0 (22/12/2026)

- Agenda : « modèles d'évènement » (nom, agenda, salles, avance, fin, couleurs, actions de début et de fin). Le plugin crée, déplace ou supprime tout seul les évènements dans le plugin Agenda d'après les réservations Vennu ; un appareil partagé par plusieurs salles attend la fin de la dernière réservation ; les actions changées à la main dans un évènement sont gardées.
- Lecture de Vennu chaque minute (au lieu de toutes les 5 minutes) : une réservation apparaît dans l'Agenda en une minute au plus.
- Avec Vennu 2.4.2, les réservations des deux prochains mois sont lues (48 heures avant).

# 0.1.0 (21/12/2026)

- Première version : clé du lieu, test de connexion, création automatique des équipements (lieu et salles), lecture de Vennu toutes les 5 minutes, calcul des valeurs toutes les minutes.
