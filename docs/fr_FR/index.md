# Plugin Vennu pour Jeedom

Ce plugin relie Jeedom à [Vennu](https://vennu.app), le site de réservation de salles. Chaque salle d'un lieu Vennu devient un équipement Jeedom qui indique si elle est occupée et dans combien de minutes commence la prochaine réservation.

Le plugin ne pilote aucun appareil lui-même. Deux façons de s'en servir :

- avec le plugin **Agenda** de Jeedom : vous préparez une fois des « modèles d'évènement » (nom, salles, vos actions de début et de fin) et le plugin crée tout seul un évènement dans l'Agenda pour chaque réservation (section 5) ;
- avec vos propres **scénarios**, par exemple : « si la prochaine réservation de la grande salle commence dans moins de 90 minutes, allumer la pompe à chaleur » (section 6).

## Ce que Vennu transmet

Seulement les salles du lieu (nom et identifiant) et les horaires des réservations **confirmées** en cours ou qui commencent dans les **deux prochains mois** (48 heures avec Vennu 2.4.1 et avant). Aucun nom, aucune adresse e-mail, aucun titre de réservation. Les réservations en attente d'approbation ne comptent pas.

La clé ne permet que de lire : elle ne permet ni de réserver, ni d'annuler, ni de voir les comptes.

## 1. Créer la clé dans Vennu

1. Connectez-vous à Vennu avec un compte propriétaire ou admin du lieu.
2. Ouvrez l'administration du lieu, onglet **Réglages**, section **Domotique (Jeedom)**.
3. Donnez un nom à la clé (par exemple « Jeedom de la salle des fêtes ») et cliquez sur **Créer une clé**.
4. Copiez la clé tout de suite : elle ne sera plus affichée. Si vous la perdez, révoquez-la et créez-en une autre.

La liste des clés montre la date de dernière lecture : vous voyez ainsi si la box lit bien Vennu. **Révoquer** coupe l'accès immédiatement.

## 2. Installer le plugin depuis GitHub

Le plugin n'est pas (encore) sur le Market Jeedom. Il s'installe depuis son dépôt GitHub. Les menus ci-dessous sont ceux de Jeedom 4.4 ; ils peuvent varier un peu selon votre version.

1. **Réglages → Système → Configuration**, onglet **Mises à jour/Market**, sous-onglet **GitHub** : cochez **Activer GitHub** et sauvegardez (aucun jeton n'est nécessaire, le dépôt est public).
2. **Plugins → Gestion des plugins**, bouton **+** (Ajouter un plugin), puis renseignez :
   - Type de source : **GitHub**
   - ID logique du plugin : `vennu`
   - Utilisateur ou organisation du dépôt : `sebts-574`
   - Nom du dépôt : `jeedom-vennu`
   - Branche : `main`
3. Sauvegardez, puis **activez** le plugin dans la liste des plugins.

Jeedom 4.2 au minimum.

## 3. Configurer le plugin

Dans la page de configuration du plugin :

- **Adresse de Vennu** : `https://vennu.app` (déjà remplie).
- **Clé du lieu** : la clé copiée à l'étape 1 (Jeedom la range chiffrée).
- **Tester la connexion** : affiche le nom du lieu et le nombre de salles.
- **Sauvegardez**, puis **Synchroniser les salles** : un équipement est créé pour le lieu et un pour chaque salle.

Rangez ensuite chaque équipement dans l'objet (la pièce) Jeedom de votre choix.

Le plugin lit Vennu et recalcule les valeurs **chaque minute**. Si Vennu ne répond pas, le dernier planning reçu continue de servir. Une nouvelle salle est ajoutée toute seule ; une salle renommée dans Vennu est renommée dans Jeedom (sauf si vous l'avez renommée vous-même) ; une salle supprimée dans Vennu n'est pas supprimée dans Jeedom, elle est marquée « Absente de Vennu ».

## 4. Les commandes

### Chaque salle

| Commande | Type | Valeur |
| --- | --- | --- |
| Occupée | info binaire | 1 pendant une réservation, sinon 0 |
| Minutes avant la prochaine réservation | info numérique (min) | minutes avant le début de la prochaine réservation ; **99999** s'il n'y en a aucune dans la période lue |
| Début de la prochaine réservation | info texte | par exemple `2026-12-22 18:00`, ou `-` |
| Fin de l'occupation en cours | info texte | par exemple `21:00` (avec la date si c'est un autre jour), ou `-` |
| Minutes avant la fin | info numérique (min) | minutes avant la fin de l'occupation en cours ; **0** si la salle est libre |
| Réservations restantes aujourd'hui | info numérique | réservations du jour pas encore finies (celle en cours comprise) |
| Rafraîchir | action | relit Vennu tout de suite |

Des réservations qui se suivent sans interruption (14:00-15:00 puis 15:00-16:00) comptent comme une seule occupation : « Fin de l'occupation en cours » vaut alors 16:00, pour ne pas couper le chauffage entre les deux.

Les heures sont celles du lieu (heure d'Oslo pour Vennu) ; les minutes sont calculées sur l'heure réelle, changement d'heure compris.

### Le lieu

| Commande | Type | Valeur |
| --- | --- | --- |
| Connexion Vennu OK | info binaire | 1 si la dernière lecture a réussi, 0 sinon |
| Dernière lecture réussie | info texte | date et heure de la box |
| Dernière erreur | info texte | message de la dernière erreur, ou `-` |
| Rafraîchir | action | relit Vennu tout de suite |

Si Vennu ne répond pas (coupure d'Internet, par exemple), le plugin garde le dernier planning reçu et continue le décompte des minutes ; « Connexion Vennu OK » passe à 0. Une réservation annulée disparaît à la lecture suivante (une minute au plus).

## 5. Agenda : évènements créés automatiquement

Le plugin **Agenda** (calendar) de Jeedom doit être installé et activé, avec au moins un agenda (Jeedom 4.4.12 ou plus, comme le plugin Agenda).

### Les modèles d'évènement

Un **modèle d'évènement** se prépare une seule fois. Dans la page du plugin, cliquez sur **Modèles d'évènement (Agenda)**, puis **Ajouter un modèle** :

- **Nom de l'évènement** : le nom affiché dans l'Agenda, par exemple `STUDIO` ou `BAT 1 Couloir`.
- **Agenda** : l'agenda où placer les évènements.
- **Salles** : la ou les salles Vennu concernées. Avec Vennu 2.4.3 et plus, les salles sont rangées par bâtiment, et vous pouvez cocher un bâtiment entier : toutes ses salles sont concernées, y compris celles ajoutées plus tard au bâtiment dans Vennu.
- **Commencer … minutes avant le début de la réservation** : l'avance, par exemple 120 pour préchauffer deux heures avant.
- **Finir … minutes après la fin** : 0 pour finir avec la réservation, un nombre négatif pour finir avant (par exemple -15).
- **Couleurs** et **Masquer sur le widget** : comme dans l'Agenda.
- **Un seul évènement par jour** (case à cocher) : toutes les réservations d'une journée donnent un seul évènement, du début de la première à la fin de la dernière, même avec un trou entre les deux. Sans la case, chaque réservation a son évènement (celles qui se chevauchent ou se suivent sont regroupées).
- **Actions de début** et **Actions de fin** : vos commandes, choisies avec le bouton à droite de chaque ligne, par exemple `#[Bâtiment 5][Studio][Confort]#` au début et `#[Bâtiment 5][Studio][Absent]#` à la fin. En été, il suffit de changer ces actions (climatiser au lieu de chauffer).
- **Actions de fin s'il y a encore une réservation le jour même ou le lendemain** (facultatif) : par exemple `Éco`, pour ne pas laisser trop refroidir la salle.
- **Actions de fin s'il n'y a aucune réservation pendant … jours** (facultatif) : par exemple `Hors gel` après 3 jours sans réservation. Nombre de jours vide : jamais.

Le plugin choisit tout seul la bonne liste d'actions de fin d'après les réservations suivantes du modèle, et la corrige si une réservation s'ajoute ou s'annule entre-temps. Une liste laissée vide est remplacée par les actions de fin ordinaires. Les réservations lues par Vennu couvrent deux mois : au-delà, le plugin ne peut pas savoir s'il y aura une réservation, et prend les actions de fin ordinaires.

**Avec le plugin Thermostat** (option Smart start) : mettez une avance de **0** et un mode du thermostat (Confort…) en action de début. Le thermostat repère lui-même l'évènement dans l'Agenda et lance la chauffe à temps, d'après la température de la pièce et de l'extérieur. Gardez une avance pour les appareils qui n'anticipent pas tout seuls (ventilation, portail…).

Quand une réservation est annulée ou déplacée, le plugin efface aussi le démarrage anticipé que le thermostat avait programmé pour elle, puis lui fait recalculer le suivant : le thermostat ne chauffe plus pour une réservation annulée, même s'il n'y a pas d'autre évènement après. Si la chauffe anticipée a déjà commencé, le plugin lance les actions de fin de l'évènement (par exemple Absent), sauf si le mode du thermostat a été changé à la main entre-temps ou si un autre évènement en cours utilise le même mode. Sans actions de fin dans le modèle, il ne lance rien.

Cliquez sur **Sauvegarder** : les évènements sont créés tout de suite pour les réservations déjà connues, puis tenus à jour à chaque lecture de Vennu (chaque minute). La liste des évènements de la page de l'Agenda ne se met à jour qu'en rechargeant la page ; le widget de l'Agenda, lui, se met à jour tout seul. **C'est l'Agenda qui lance vos actions**, exactement comme pour un évènement créé à la main ; le plugin ne fait que placer les évènements aux bons horaires.

Une même salle peut avoir plusieurs modèles (par exemple un pour le chauffage de la salle, un pour la ventilation, avec des avances différentes).

### Appareil partagé par plusieurs salles

Un couloir, une ventilation ou un portail peut servir à plusieurs salles. Cochez toutes ces salles dans **le même modèle** : quand leurs réservations se chevauchent ou se suivent, le plugin ne crée qu'un évènement, qui se termine à la fin de la **dernière** réservation. Exemple : BAT 1 réservé de 12 h à 14 h, cabine de traduction de 13 h à 16 h, même couloir → un seul évènement « Couloir » de 12 h à 16 h, et le couloir n'est coupé qu'à 16 h.

De même, deux réservations d'une salle qui se touchent une fois l'avance appliquée donnent un seul évènement (le chauffage n'est pas coupé entre les deux).

### Quand une réservation change

- Réservation **déplacée** dans Vennu : l'évènement est déplacé.
- Réservation **annulée** : l'évènement est supprimé. S'il était déjà commencé, ses actions de fin sont lancées avant.
- Vous changez les **actions** (ou le nom, les couleurs) d'un évènement à la main dans l'Agenda : le plugin **garde votre changement** pour cet évènement ; ses horaires suivent toujours la réservation. Les autres évènements suivent toujours le modèle.
- Vous changez le **modèle** : les évènements à venir que vous n'avez pas modifiés à la main prennent les nouvelles actions.
- Vous supprimez ou désactivez un modèle : ses évènements à venir sont supprimés.
- Les évènements **passés** ne sont jamais touchés : ils restent dans l'Agenda.

Si Vennu ne répond pas, les évènements restent tels quels jusqu'à la lecture suivante réussie.

Les évènements créés par le plugin sont des évènements ordinaires de l'Agenda (sans répétition). Ne les recopiez pas à la main : modifiez plutôt le modèle.

## 6. Exemples de scénarios

Dans les exemples, la salle s'appelle « Grande salle » et elle est rangée dans l'objet « Salle des fêtes ». Remplacez les commandes de chauffage par les vôtres.

**Préchauffer 90 minutes avant et chauffer pendant la réservation**

- Mode : programmé, toutes les 5 minutes (`*/5 * * * *`).
- SI `#[Salle des fêtes][Grande salle][Occupée]# == 1 OU #[Salle des fêtes][Grande salle][Minutes avant la prochaine réservation]# < 90`
- ALORS allumer la pompe à chaleur
- SINON l'éteindre (ou la mettre en mode hors-gel)

Grâce à la valeur 99999, « moins de 90 » n'est jamais vrai quand aucune réservation n'est prévue.

**Couper un peu avant la fin**

- SI `#[Salle des fêtes][Grande salle][Occupée]# == 1 ET #[Salle des fêtes][Grande salle][Minutes avant la fin]# < 20 ET #[Salle des fêtes][Grande salle][Minutes avant la prochaine réservation]# > 60`
- ALORS baisser la consigne

**Être prévenu si la box ne lit plus Vennu**

- Déclencheur : `#[Aucun][<nom du lieu>][Connexion Vennu OK]#`
- SI `#[Aucun][<nom du lieu>][Connexion Vennu OK]# == 0` ALORS envoyer une notification.

Conseil : commencez par une seule salle, et vérifiez quelques jours que les valeurs suivent bien le planning de Vennu avant de brancher le chauffage.

## Journal

Le journal du plugin (Analyse → Logs → `vennu`) note les lectures en mode Debug, les salles ajoutées, les évènements de l'Agenda créés, déplacés ou supprimés, et les erreurs. La clé n'y est jamais écrite.

## Licence

AGPL-3.0 (voir le fichier `LICENSE`).
