# Guide de l'application Club Foot

Ce guide décrit l'application de gestion de club de football, page par page. Il sert de référence à l'assistant d'aide.

## Les comptes et les droits

- **Encadrement** : président, dirigeants, éducateurs, secrétaire, trésorier, personnel médical. Ils voient le menu complet selon leurs droits.
- **Administrateur** : la personne qui a créé le club, et ceux à qui elle donne ce droit. Il voit en plus, en haut à droite : Sponsors, Utilisateurs, Catégories, Apparence, Paiement en ligne.
- **Famille** : un joueur ou ses parents. Ils ont un « espace famille » simple : Mon espace, Calendrier, Boutique (si ouverte), Messages.
- **Médical seul** (médecin, kiné) : seulement l'Infirmerie, les dossiers médicaux et les messages.
- **Donner des droits** à un éducateur ou un dirigeant : menu **Utilisateurs** (administrateur) → son compte → chaque compte reçoit des secteurs (École de foot, Préformation, Formation, Élite, Pro) et des droits par section (Infirmerie, Visite médicale, Scolarité, Discipline, Tests physiques, Finances), en « voir » ou « modifier ». Le **tableau des droits** (Utilisateurs → Droits) montre qui a accès à quoi.
- **Mon compte** (son nom, en haut à droite) : changer son mot de passe ; **Mes e-mails** : cocher les e-mails reçus (familles : convocations, messages, entraînements annulés, boutique ; encadrement : messages). Décoché : l'information reste dans l'application et la notification part quand même ; les messages « Important » et les e-mails du compte (mot de passe, activation) partent toujours. Raccourci « Mes e-mails » sur l'accueil de l'espace famille. Mot de passe oublié : lien sur la page de connexion, un e-mail est envoyé.

## Premiers pas d'un nouveau club

L'accueil affiche ces « premiers pas » avec une jauge tant qu'ils ne sont pas faits.
- **Créer le club** : page « Créer mon club » (lien sur la page de connexion), 30 jours d'essai gratuit.
- **Logo et couleurs** : menu **Apparence** (en haut à droite, administrateur) : envoyer le logo du club et choisir ses couleurs ; tout le monde les voit.
- **Catégories** (équipes) : menu **Catégories** (en haut à droite, administrateur). U7 à Vétérans sont proposées. **Nouvelle catégorie** pour en ajouter une (ex. « U18 », « U13 Filles ») avec son secteur ; on peut renommer, ou supprimer une catégorie inutilisée. Une nouvelle catégorie « U.. » se range toute seule à sa place d'âge ; les flèches ↑ ↓ changent l'ordre. On y règle aussi la durée d'un match.
- **Encadrement** : ajouter les éducateurs et dirigeants.
- **Joueurs** : menu **Joueurs**, un par un ou tous d'un coup (voir la rubrique Joueurs).
- **Équipes** (menu du haut) : une carte par équipe (les siennes d'abord) : éducateurs, nombre de joueurs, bilan V-N-D, place au classement, prochain match, et des raccourcis Joueurs, Matchs, Statistiques, Séances (plus Présences et Planning avec le droit « modifier »). L'équipe choisie reste sélectionnée sur les autres pages.
- **Comptes des éducateurs** : menu **Utilisateurs** → **Nouvel utilisateur** : e-mail, mot de passe, puis cocher ses droits (secteurs et sections). Dans **Droits d'accès**, chaque secteur (École de foot, Préformation…) a trois étapes, comme l'Infirmerie : — (rien), **voir** (joueurs, effectifs, matchs, séances, statistiques et classement en consultation, sans aucun bouton pour modifier) et **modifier** (tout le secteur).

## Accueil

Résumé du club : nombre de joueurs, d'équipes, matchs de la semaine, bilan de la saison ; « fil du club » qui défile (prochains matchs, événements) ; alertes (contrôle technique du minibus, permis à contrôler, contrats qui se terminent) ; « Mes tâches » et tâches en cours.

Sur toutes les pages, en bas à droite : le bouton « ? » ouvre l'aide (posez votre question) ; dans une longue page, un bouton « ↑ » apparaît juste au-dessus quand on a descendu, et remonte en haut d'un clic.

## Joueurs

- **Liste** : filtrer par catégorie, actifs ou anciens, recherche par nom. Sur téléphone, une fiche par ligne.
- **Nouveau joueur** : nom, prénom, date de naissance, catégorie, poste, pied fort, licence, adresse, téléphones et e-mails du joueur et des parents (parent 1 et parent 2), ancien club, droit à l'image, autorisation de soins, autorisation de partir seul, transport.
- **Joueur venu d'un autre club de l'application** : sur sa fiche, un bloc « Historique dans un autre club » apparaît si le même joueur existe ailleurs (même licence, ou mêmes nom, prénom et date de naissance) ; on ne voit ni le club ni les données. « Demander l'accord » : un e-mail part à la famille (parents, ou le joueur s'il est majeur) avec un lien pour accepter ou refuser ; sans adresse e-mail, l'ancien club valide (accueil → « Voir et répondre », en confirmant avoir l'accord de la famille). Copié après accord : saisons jouées (matchs, buts, passes, temps de jeu, cartons), tests physiques, informations manquantes (naissance, licence, poste, photo), et les coordonnées si la famille coche la case. Jamais : médical, discipline, notes et appréciations. Dans l'ancien club, le joueur passe en ancien joueur. Sans réponse : annulé après 30 jours.
- **Fiche du joueur** : identité, contacts, statistiques, présences, tests physiques et progression, discipline, scolarité, infirmerie (selon les droits), accès famille.
- **Importer des joueurs** (Joueurs → Importer) :
  1. Préparer un fichier Excel avec une première ligne de titres. Seuls « Nom » et « Prénom » sont obligatoires. Colonnes reconnues : Date de naissance, Catégorie (ou Équipe), Poste, Pied fort, N° licence, Adresse, Code postal, Ville, Portable du joueur, E-mail du joueur, Portable parent 1, E-mail parent 1, Portable parent 2, E-mail parent 2, Lieu de naissance, Nationalité, Date d'arrivée. Les autres colonnes sont ignorées. Un fichier modèle est téléchargeable sur la page.
  2. Dans Excel : Fichier → Enregistrer sous → CSV (séparateur point-virgule). Dates au format JJ/MM/AAAA. 1000 joueurs au plus par fichier.
  3. Choisir le fichier et une « catégorie par défaut » (pour les lignes sans catégorie), puis « Vérifier le fichier ».
  4. Un aperçu ligne par ligne s'affiche : erreurs, avertissements (poste non reconnu…), doublons (joueurs déjà présents, ignorés). Puis « Importer ».
  Postes reconnus : Gardien, Défenseur, Latéral droit, Latéral gauche, Milieu, Milieu offensif droit, Milieu offensif gauche, Attaquant ; pied : Droitier, Gaucher, Ambidextre.
- **Joueur surclassé toute la saison** (ou en renfort d'une équipe plus jeune) : Joueurs → choisir l'équipe dans le filtre → en bas, « Joueurs d'autres équipes, toute la saison » → choisir le joueur → « + Ajouter au groupe ». Il reste dans son équipe et fait aussi partie de ce groupe toute la saison : convocations de match (dans le groupe de l'équipe, son équipe entre parenthèses), présences et convocations aux entraînements, messages à l'équipe, séance automatique, effectif. « Retirer » l'enlève quand on veut ; à la saison suivante, il n'y est plus. Sa fiche indique « Surclassé toute la saison en U15 ».
- **Effectifs** (Joueurs → Effectifs) : nombre de joueurs par âge et par catégorie ; imprimable en A4.
- **Listing** : liste imprimable (A4) et exportable vers Excel (CSV) des joueurs, de l'encadrement, de tout le club ou des contacts extérieurs.
- **Familles** : liste des comptes famille.

## Accès famille (comptes des joueurs et des parents)

- Depuis la fiche d'un joueur, partie « Accès famille » : inviter l'adresse e-mail du joueur ou des parents. Un lien d'activation est envoyé par e-mail (valable 14 jours) ; s'il n'y a pas d'e-mail réglé, le lien est affiché pour l'envoyer soi-même (SMS, WhatsApp).
- La famille choisit son mot de passe et accepte les conditions d'utilisation.
- Un même parent peut suivre plusieurs enfants (fratrie).
- Un joueur majeur décide lui-même de l'accès de ses proches à son espace.

## Encadrement

Onglets : Éducateurs, Dirigeants, Administratifs, Bénévoles, Arbitres, Organigramme, Numéros utiles. Fiches avec diplôme et date, permis, équipes encadrées, contacts. « Anciens » pour ceux qui sont partis.
- **Organigramme** : schéma en arbre des postes (président, bureau, responsables) ; « organigramme type » pour démarrer ; chaque poste reçoit une personne de l'encadrement.
- **Numéros utiles** : stade, district, mairie, comptable, transporteur… ; les numéros d'urgence (SAMU 15, pompiers 18, 112…) s'affichent automatiquement.

## Calendrier

Le mois en cours : matchs, entraînements (annulés barrés), événements, stages, tournois ; toutes les équipes ou une seule ; flèches pour changer de mois. Sur téléphone, la liste des jours qui ont une activité. Boutons vers Événements, Stages, Tournois, Matchs, Planning des entraînements.

## Matchs

- **Nouveau match** : équipe, date, heure, domicile / extérieur, adversaire, lieu, compétition.
- **Importer le calendrier** (Matchs → Importer) : copier-coller la page calendrier de l'équipe sur le site de la FFF ou de Transfermarkt ; ou bouton favori « ➜ Club Foot » à installer dans la barre de favoris et à cliquer sur la page FFF. Pour une équipe déjà importée, « Mettre à jour une équipe » (Matchs → Importer) ouvre sa page FFF d'un clic : il reste à cliquer sur le favori.
- **Page d'un match** : boutons Convocation, Feuille de match, ⏱ En direct, Statistiques du direct, Compte rendu aux familles (quand le score est saisi), Transport (match à l'extérieur), Supprimer.
- **Feuille de match** (bouton « Feuille de match » de la page du match ; titulaires placés sur le terrain avec « Placer les joueurs » du cadre Composition) : météo, terrain, scores (et mi-temps), joueurs avec numéro, case **Titulaire** (sur le terrain au coup d'envoi : cochée d'office pour les numéros 1 à 11, modifiable, un titulaire peut porter le n° 23 ; jamais plus de titulaires que de joueurs sur le terrain : 11, 8 ou 5 selon la catégorie, ou d'après le système de jeu choisi, avec le compteur « Titulaires cochés : 9 / 11 ») et poste, temps de jeu, note, cartons, remplacements, buts (buteur, passeur, minute, façon de marquer), rapport de l'éducateur. Pour chaque but, **⚽ Placer** (colonne « Terrain ») ouvre le terrain : déplacer le ballon au départ du tir, tirer la flèche jusqu'à l'entrée dans le but, **Valider**, puis enregistrer le match ; les schémas « Buts marqués / encaissés » s'affichent sur la page du match. Si une convocation existe, la feuille est préremplie avec les présents.
- **Composition** : schéma du terrain, titulaires placés selon le système de jeu, déplaçables au doigt.
- **Compte rendu aux familles** : envoie le score et les buteurs aux familles de l'équipe, avec un mot de l'éducateur.
- **Championnat** : classement de la poule (copié de la FFF), forme, prochain adversaire ; on peut taper les scores des autres matchs de la poule et le classement se recalcule.
- **Tournois** : fiche du tournoi, matchs du tournoi, convocation, transport.

## Convocations

1. Sur la page du match → **Convocation** (étapes numérotées : déplacement, rendez-vous, joueurs convoqués, réponses, envoi, message du groupe).
2. Cocher les joueurs (ceux de l'équipe, et si besoin des catégories voisines), indiquer l'heure et le lieu du rendez-vous et un message.
3. **Enregistrer et envoyer** : la convocation part (e-mail, espace famille, notification sur le téléphone) aux joueurs cochés **qui ne l'ont pas encore reçue** — tous la première fois, ensuite seulement les joueurs ajoutés. Personne ne la reçoit deux fois. (« Enregistrer sans envoyer » pour préparer à l'avance.) Familles sans espace : bouton SMS depuis le téléphone, ou le message du groupe (WhatsApp).
4. Les familles répondent « Présent » ou « Absent » (avec motif) depuis leur espace (bouton « Convoc. » de la barre du bas sur téléphone, avec une pastille tant qu'une réponse est attendue). Chaque réponse est aussi envoyée en **message** aux éducateurs de l'équipe (Messagerie, notification, e-mail), qui peuvent y répondre ; l'éducateur voit les réponses et peut **relancer** ceux qui n'ont pas répondu.
5. **Un convoqué empêché** (malade, blessé…) : taper le motif sur sa ligne dans les réponses, puis **Remplacer** : il est noté absent ; cocher son remplaçant et **Enregistrer et envoyer** (seul le remplaçant la reçoit).
6. Facultatif : **📣 Envoyer la convocation définitive** quand le groupe est fixé (tous les convoqués sauf les absents).
Le déplacement (car, minibus, voitures, heure et lieu de départ) apparaît dans la convocation s'il est noté dans Transport.
- **Noter ou valider toutes les réponses** (éducateur) : réponses reçues par téléphone ou de vive voix : dans le tableau « Réponses » de la convocation, choisir Présent / Absent (et le motif) pour chaque joueur, puis **Enregistrer toutes les réponses** (un seul bouton pour tout le tableau). **Tous les sans-réponse : présents** note d'un coup présents tous ceux qui n'ont pas répondu.

## Match en direct (table de statistiques sur tablette)

Pour noter les actions pendant le match, au bord du terrain, sur une tablette (marche aussi sur téléphone et ordinateur).
1. Page du match → **⏱ En direct**.
2. **Coup d'envoi** lance le chrono ; « Pause », « −1 / +1 » pour corriger la minute, « Fin de période » (le terrain change de côté à la mi-temps).
3. Pour chaque action, trois touches : **le joueur**, **l'action**, **la zone** du terrain (18 zones). La minute est prise au chrono.
   Actions : bonne / mauvaise passe, duel gagné / perdu, bon / mauvais contrôle, frappe cadrée / hors cadre, tête cadrée / hors cadre, centre, corner, but, carton jaune, carton rouge. Pour l'**adversaire**, le bloc « Adversaire » sous les joueurs : toucher directement son action (frappe ou tête adverse cadrée / hors cadre, corner, but, carton jaune ou rouge adverse), puis la zone.
4. **Un but** : après une frappe ou une tête cadrée, toucher **⚽ C'était un but !** (ou le bouton **B But** puis la zone) ; une fenêtre montre le but et ses poteaux : déplacer le **ballon** là où part le tir, tirer la **pointe de la flèche** jusqu'à l'endroit où il entre dans le but, choisir **Tir, Tête ou Contre son camp** et le **passeur décisif** s'il y en a un, puis **Enregistrer le but**. Même chose pour un but adverse (après une frappe ou une tête adverse cadrée). Dans le bilan, « Les buts » montre ces tracés.
5. **Un changement** (remplacement) : cadre **Changements** sous les joueurs → **⇄ Faire un changement** ; choisir le joueur qui **sort**, celui qui **entre**, la minute (prise au chrono, −1 / +1 pour corriger) et le motif (choix de l'entraîneur, blessure, carton blanc ou carton rouge). Seuls les joueurs **sur le terrain** peuvent sortir et seuls les **remplaçants** peuvent entrer ; un joueur sorti peut revenir plus tard. Avant le match, touchez **⚽ Titulaires** (à côté de « 1. Joueur ») puis les joueurs qui commencent le match (vert : terrain, gris : banc), et **✓ Terminé** ; commun à toutes les tablettes. Sans ce choix : les titulaires cochés sur la feuille de match, sinon les numéros 1 à 11. Le choix fait sur la tablette coche aussi les cases « Titulaire » de la feuille. **Personne (sans remplaçant)** : le joueur sort sans être remplacé (plus de remplaçant, blessure…). **Carton blanc** (exclusion temporaire) : le joueur sort 10 minutes sans être remplacé, puis revient sans changement ; reporté sur la feuille en carton blanc (10 minutes retirées du temps de jeu). **Carton rouge** : note un carton rouge, personne n'entre. Les changements faits s'affichent dans le cadre (« 60' ↓ 9 ↑ 14 »), dans le journal et dans le bilan, et aussitôt dans les **Remplacements** de la feuille (les temps de jeu se recalculent).
5. Le **journal** en dessous : ✎ pour corriger une action (pour un but ou un changement : sa fenêtre), ✕ pour la supprimer.
5. **Infos du match** (en bas) : terrain, météo, vent et température, enregistrés sur la feuille de match.
5. **✎ Numéros** (à côté de « 1. Joueur ») : donner ou changer les numéros de maillot ; « ? » = joueur sans numéro.
6. **Plusieurs tablettes** : chacune choisit « Mes statistiques » (par exemple passes sur l'une, duels sur l'autre) ; chrono, score et journal sont communs ; chacun corrige ses propres actions. Mieux vaut un compte par personne.
7. **Sans réseau au stade** : ouvrir la page « En direct » une fois avant le match avec du réseau (« 📶 Sans réseau : OK » s'affiche) ; au stade, le site affiche la liste des matchs gardés sur la tablette ; les actions partent quand le réseau revient.
8. **Plein écran** cache les barres du navigateur ; l'écran reste allumé pendant le match.
Après le match : **Voir le bilan du match** (au-dessus du journal) : passes réussies, duels gagnés, contrôles, frappes, têtes, centres, corners, cartons ; tableau par joueur avec une ligne « Équipe » (totaux, cartons compris) ; carte du terrain (zones les plus jouées : une action, toutes nos actions, tout ce qu'a fait l'adversaire, ou un joueur) ; quarts d'heure. Le bilan ouvert sous la saisie se met à jour tout seul.

**Feuille de match et direct se tiennent à jour tout seuls** : chaque but, carton ou changement noté, corrigé ou supprimé sur une tablette l'est aussi sur la feuille de match (score et temps de jeu recalculés) ; et ce qui est saisi, corrigé ou supprimé sur la feuille (buts, cartons, remplacements) arrive dans le direct et sur les tablettes en quelques secondes. Si la feuille était ouverte pendant qu'une tablette la modifiait, son enregistrement est refusé (rien n'est effacé) : elle se rouvre à jour. Le bouton « Reporter sur la feuille de match » ne sert plus qu'à rattraper des actions notées avant cette mise à jour automatique.

## Statistiques

Par équipe et par saison : bilan (victoires, nuls, défaites), forme, domicile / extérieur, par compétition, buts par quart d'heure, meilleurs buteurs et passeurs ; par joueur : temps de jeu, buts, passes, cartons, moyenne des notes.

Onglet **Actions** : tout ce qui a été noté en direct, additionné sur les matchs suivis de la saison. Pour chaque joueur et pour l'équipe : passes, duels, contrôles (réussis / ratés et %), frappes, têtes, centres, buts, passes décisives. Choix « Totaux » ou « Moyennes par 90 minutes » (à partir de 90 minutes jouées) ; ▲ / ▼ à côté d'un pourcentage : le joueur fait au moins 5 points de mieux / de moins que l'équipe. En haut : frappes et corners pour et contre par match ; en bas : les quarts d'heure de tous les matchs. Sur la **fiche du joueur**, partie « Actions de match » : ses chiffres par saison (et par 90 minutes), puis match par match, comparés à l'équipe dans les mêmes matchs.

Les familles voient les statistiques de leur enfant (sans les notes).

## Présences et entraînements

- **Planning** (Entraînements → Planning) : créneaux réguliers par équipe (jour, heure, lieu) ; les entraînements sont générés pour les semaines à venir. Annuler un entraînement prévient les familles par e-mail et notification ; on peut le rétablir.
- Les familles signalent les absences depuis leur espace.
- **Séances** (Entraînements) : en haut de la page, « ⚡ Séance automatique », « 📚 Bibliothèque » et « ✏️ Création d'une séance » (à la main, avec des exercices et un schéma du terrain) ; la séance s'affiche sur le planning. Depuis le planning, « Préparer la séance » ouvre ce choix avec la date et l'équipe déjà remplies.
- **Séances** (Entraînements) : préparer une séance avec des exercices et un schéma du terrain ; elle s'affiche sur le planning.
- **Schéma d'un exercice** : placer joueurs, adversaires, ballons, cônes, plots, buts, mannequins, flèches, zones et textes, puis les déplacer au doigt ou à la souris. **Flèche** : passe (trait plein), course (pointillés) ou conduite de balle (ondulée). Pour **plier une flèche** (un déplacement qui tourne) : la sélectionner, puis tirer un des petits ronds **＋** au milieu de la flèche ; on peut la plier à plusieurs endroits. **Tracé : courbe** (arrondi) ou **angles** (lignes droites) ; double-clic sur un point de pliage pour le retirer, **Redresser** pour remettre la flèche droite. **Étapes** : animer l'exercice : ajouter une étape, puis déplacer les joueurs et ballons à leur nouvelle place ; « Lire l'animation » les fait glisser d'une étape à l'autre. **Courber le trajet** d'un joueur ou d'un ballon (contourner un cône, un appel en courbe) : à l'étape voulue, le sélectionner, puis tirer le rond **＋** sur son trajet en pointillés ; plusieurs points possibles ; double-clic sur un point pour le retirer, **Redresser** pour un trajet direct.
- **Bibliothèque** : onglet « Exercices » (248 exercices types par thème et par âge, animés, avec un groupe « Gardien de but » à côté des groupes d'âge (ses ateliers de tous les âges, l'âge indiqué sur chaque carte), des exercices par poste, par système de jeu (4-4-2, 4-3-3, 3-5-2, 3-4-3), de la jonglerie et du futsal ; la recherche trouve aussi un thème, par exemple « vivacité » ; un clic sur une pastille de groupe n'affiche que ce groupe, rangé par famille de thèmes (Attaque, Défense, Construction du jeu, Technique, Physique, Coups de pied arrêtés) avec un raccourci vers chaque famille ; « Tous » remet tous les groupes) et onglet « 🚩 Coups de pied arrêtés » (corners, coups francs, touches).
- **Séance automatique** (Entraînements → « ⚡ Séance automatique ») : choisir l'équipe, la date, la durée (1 h à 1 h 45) et ce qu'on veut travailler, thèmes rangés par famille : Attaque, Défense, Construction du jeu, Technique, Physique, Coups de pied arrêtés, Gardien de but (« Spécifique gardien » seul : une séance faite uniquement d'ateliers du gardien ; avec un autre thème : un atelier du gardien en plus, à faire à côté du groupe), plus un objectif en quelques mots. Plus simple : écrire quelques mots dans la case de l'assistant (« conduite de balle », « vivacité U13 ») et cliquer sur « Générer avec l'assistant » : la séance est faite tout de suite (sur téléphone, elle s'ouvre directement) ; une phrase plus longue est envoyée à l'IA, qui ajoute un exercice sur mesure. La séance est composée avec la bibliothèque au niveau de l'équipe : échauffement, 2 ou 3 exercices sur les thèmes, jeu final, durées calées sur le total. Indiquer les **joueurs présents** (prérempli : effectif moins les absences signalées) : les exercices trop gros sont écartés et chaque exercice dit comment répartir les joueurs (« Effectif du jour » : ateliers identiques, joueurs en appui, deux matchs en même temps…), pour que personne n'attende. Absents de dernière minute : sur la séance, « Adapter au nombre de joueurs » garde le thème et les durées, remplace les exercices devenus trop gros et refait la répartition. Les exercices des 4 dernières séances de l'équipe sont évités. Elle est enregistrée et se modifie comme une autre ; bouton « Télécharger en PDF / Imprimer » (choisir « Enregistrer au format PDF »). Une nouvelle demande donne une séance différente.
- **Tests** : catalogue de 29 tests physiques et techniques (VMA, sprints, détente, jonglerie…) avec protocole et âges conseillés. **Séance de tests** : choisir une équipe ou tout un secteur (École de foot, Préformation, Formation…), cocher les tests, saisir les résultats de tous les joueurs dans un tableau.
- **Progression** : courbes par test pour chaque joueur, vue de l'équipe.
- **Effort ressenti (RPE)** : les joueurs notent l'effort de 1 à 10 depuis leur espace après chaque séance ou match ; l'encadrement voit la charge et une alerte en cas de forte hausse.

## Messages

- Écrire à tout le club (administrateur), à une catégorie, aux convoqués d'un match (tous, présents, sans réponse, absents), à des joueurs choisis, à des collègues de l'encadrement, au corps médical.
- Case « Information importante » : bandeau en tête de l'espace famille.
- Les familles répondent ; les réponses arrivent en fil privé. Avis par e-mail et notification.

## Tâches

Confier une tâche à un membre de l'encadrement ou à un joueur (sa famille la voit et indique « C'est fait ») : objet, catégorie ou tout le club, échéance, urgence, tâche privée possible. Le nombre de tâches en cours apparaît sur le menu (en jaune quand l'une est pour soi). Seul celui qui l'a confiée la modifie.

## Archives

Saisons passées par équipe : joueurs, statistiques, coach de la saison ; anciens joueurs et membres de l'encadrement.

## Recrutement

Détections et joueurs observés (grilles par poste) ; candidatures de l'encadrement avec CV, suivi (à étudier, entretien, retenu, refusé) et intégration dans l'encadrement.

## Scolarité et discipline

- **Scolarité** : établissement, classe, bulletins, niveau, sanctions scolaires (droit Scolarité).
- **Discipline** : sanctions foot et hors foot pour tous les joueurs, majeurs compris (droit Discipline) ; amende avec montant, « Payée » d'un clic, total et reste à payer ; les amendes encaissées comptent dans les Finances ; le joueur (ou ses parents s'il est mineur) voit ses amendes dans son espace.

## Infirmerie

Blessures (type, lieu, date, arrêt, reprise de l'entraînement et des matchs), atlas du corps pour localiser la blessure, contacts médicaux, visite médicale (poids, taille…), statistiques des blessures. Données très confidentielles : l'accès aux données médicales s'ouvre par un **code envoyé par e-mail**, pour une durée limitée (« 🔓 Médical jusqu'à … » en haut, bouton « Fermer »). Le médecin du club peut donner les droits médicaux.

## Transport

Déplacements (car, minibus du club, voitures personnelles, train), créés aussi depuis un match ou un tournoi ; heure et lieu de départ ; frais kilométriques par conducteur (barème modifiable, péages, parking), remboursés ou donnés au club avec récapitulatif pour le reçu fiscal ; véhicules du club avec alertes (assurance, contrôle technique, révision) ; conducteurs avec contrôle du permis chaque année.

## Finances (droit Finances)

- **Cotisations** : tarif par catégorie et par saison, paiements de chaque joueur en plusieurs fois (chèque, virement, espèces, carte, Pass'Sport), réductions, reste à payer, filtre « à payer ».
- **Opérations** : recettes et dépenses avec justificatif (entrées des matchs, buvette, subventions, matériel, arbitrage…).
- **Contrats** : avec PDF et alerte 60 jours avant la fin.
- **Synthèse de la saison** et solde ; recettes automatiques : amendes encaissées, stages réglés, boutique.

## Paiement en ligne (HelloAsso) et boutique

- **Paiement en ligne** (administrateur, en haut à droite) : relier le compte HelloAsso du club (gratuit pour le club, l'argent va directement au club) en suivant l'étape guidée ; les identifiants sont vérifiés tout de suite. Les familles paient alors depuis leur espace les cotisations (en une ou plusieurs fois, jusqu'à 4), les stages payants et la boutique ; tout s'enregistre dans les Finances.
- **Boutique** (droit Finances) : vendre aux familles maillots, survêtements, sacs… : articles avec photo, prix, tailles et stock ; les familles commandent depuis leur espace pour un enfant (avec remarque, ex. flocage), paient en ligne ou au club ; suivi « à régler, payée, prête, remise » ; la famille est prévenue quand c'est prêt.

## Vie du club

- **Événements** : fête, repas, assemblée générale, réunion, sortie, loto… ; affichés dans le calendrier et l'espace famille (sauf réunions internes).
- **Stages** : dates, lieu, équipes, tarif, places, programme ; stage obligatoire (tous inscrits d'office) ou inscriptions depuis l'espace famille jusqu'à une date limite.
- **Sponsors** (administrateur) : fiches et participations par saison (argent, maillots, matériel, panneau).

## Espace famille (joueurs et parents)

- **Mon espace** : prochains matchs et convocations, entraînements, statistiques de l'enfant, amendes, tâches, cotisation à payer, stages, information importante.
- **Répondre à une convocation** (famille) : **Mon espace** → la carte du match → **Présent** ou **Absent** (avec le motif). On peut changer sa réponse tant que le match n'a pas eu lieu. L'éducateur voit la réponse tout de suite.
- **Signaler une absence à l'entraînement** (famille) : **Mon espace** → les prochains entraînements → **Absent** sur la séance concernée, avec le motif.
- **Payer la cotisation** (famille) : **Mon espace** → la carte de la cotisation → **Payer en ligne** (en une ou plusieurs fois), si le club a activé le paiement en ligne ; sinon, voir avec le trésorier du club. Même chose pour un stage payant.
- **Commander à la boutique** (famille) : menu **Boutique** → choisir l'article et la taille → panier → commander pour l'enfant, puis payer en ligne ou au club.
- **Calendrier** du mois : matchs (ceux où l'enfant est convoqué signalés), entraînements, événements, stages, tournois.
- **Boutique** (si le club l'a ouverte), **Messages** avec l'encadrement.
- **Notifications sur le téléphone** : carte « Notifications » dans l'espace → Activer. Sur iPhone, il faut d'abord installer l'application : dans Safari, bouton Partager → « Sur l'écran d'accueil », puis l'ouvrir depuis l'icône. Sur Android : menu du navigateur → « Installer l'application » ou « Ajouter à l'écran d'accueil ».

## Club de démonstration

« FC Démo des Coteaux » : données inventées pour présenter l'application, remises à zéro chaque nuit (et par le bouton « Remettre la démo à zéro »). Comptes : president@demo.org, educateur@demo.org (Karim, éducateur U13 et U15, celui des deux enfants du parent), educateur.seniors@demo.org (Patrick, éducateur des seniors, celui du joueur), parent@demo.org, joueur@demo.org, mot de passe demo2026. Aucun e-mail n'est envoyé vers ces adresses.

## Formules et pages légales

Formules par club : Essentiel (vie de chaque semaine), Club (gestion du club), Formation (progression des joueurs) ; détail et prix dans les conditions générales de vente. Liens en bas de chaque page : mentions légales, conditions d'utilisation, conditions de vente, politique de confidentialité.
