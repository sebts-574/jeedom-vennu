# Plugin Vennu pour Jeedom

Ce plugin relie Jeedom à [Vennu](https://vennu.app), le site de réservation de salles. Chaque salle d'un lieu Vennu devient un équipement Jeedom qui indique si elle est occupée et dans combien de minutes commence la prochaine réservation.

Le plugin ne pilote aucun appareil. C'est vous qui écrivez vos scénarios, par exemple : « si la prochaine réservation de la grande salle commence dans moins de 90 minutes, allumer la pompe à chaleur ».

## Ce que Vennu transmet

Seulement les salles du lieu (nom et identifiant) et les horaires des réservations **confirmées** en cours ou qui commencent dans les **48 prochaines heures**. Aucun nom, aucune adresse e-mail, aucun titre de réservation. Les réservations en attente d'approbation ne comptent pas.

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

Le plugin lit Vennu **toutes les 5 minutes** et recalcule les valeurs **toutes les minutes** à partir du dernier planning reçu. Une nouvelle salle est ajoutée toute seule ; une salle renommée dans Vennu est renommée dans Jeedom (sauf si vous l'avez renommée vous-même) ; une salle supprimée dans Vennu n'est pas supprimée dans Jeedom, elle est marquée « Absente de Vennu ».

## 4. Les commandes

### Chaque salle

| Commande | Type | Valeur |
| --- | --- | --- |
| Occupée | info binaire | 1 pendant une réservation, sinon 0 |
| Minutes avant la prochaine réservation | info numérique (min) | minutes avant le début de la prochaine réservation ; **99999** s'il n'y en a aucune dans les 48 heures |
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

Si Vennu ne répond pas (coupure d'Internet, par exemple), le plugin garde le dernier planning reçu et continue le décompte des minutes ; « Connexion Vennu OK » passe à 0. Une réservation annulée disparaît à la lecture suivante (5 minutes au plus).

## 5. Exemples de scénarios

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

Le journal du plugin (Analyse → Logs → `vennu`) note les lectures en mode Debug, les salles ajoutées et les erreurs. La clé n'y est jamais écrite.

## Licence

AGPL-3.0 (voir le fichier `LICENSE`).
