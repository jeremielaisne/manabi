# Rapport — Socle local de génération de cours par IA

## Périmètre réalisé

Le socle local de génération est en place pour préparer le premier incrément Manabi. Il couvre :

- le modèle des paramètres de génération ;
- leur validation avec les contraintes Symfony ;
- la validation structurelle d’une réponse JSON de cours ;
- les tests unitaires des cas valides et invalides.

Aucun fournisseur IA n’est appelé. Aucun cours n’est sauvegardé et aucun écran de prévisualisation n’a été ajouté.

## Fichiers créés

### Code

- app/src/AI/CourseGeneration/GenerationParameters.php
  - Contient la matière déjà chargée côté serveur, le thème, le niveau, le nombre de leçons et le nombre de QCM par leçon.
  - Valide le thème non blanc et limité à 500 caractères.
  - Accepte uniquement les niveaux beginner, intermediate et advanced.
  - Valide les plages de 3 à 8 leçons et de 3 à 5 exercices par leçon.
  - Exige un objet Subject avec un identifiant.

- app/src/AI/CourseGeneration/GenerationContract.php
  - Centralise les constantes de niveaux, de plages, de type d’exercice et les limites de longueur du contrat.
  - Distingue les limites alignées sur les entités de celles qui sont des garde-fous techniques proposés.

- app/src/AI/CourseGeneration/GeneratedCourseJsonValidator.php
  - Décode le JSON avec gestion explicite des erreurs.
  - Exige les clés prévues et rejette les clés inconnues ou manquantes.
  - Contrôle les types, les limites, le nombre de leçons et d’exercices, ainsi que les positions séquentielles.
  - Accepte uniquement des exercices multiple_choice, avec 3 à 5 choix distincts et exactement une réponse correcte présente parmi les choix.
  - Retourne une structure normalisée et documentée par un type PHPStan.

### Tests

- app/tests/AI/CourseGeneration/GenerationParametersTest.php
  - Vérifie des paramètres valides, tous les niveaux pris en charge, les bornes, le thème vide ou trop long, et l’absence de matière chargée.

- app/tests/AI/CourseGeneration/GeneratedCourseJsonValidatorTest.php
  - Vérifie une réponse valide, le JSON mal formé, une racine incorrecte, les champs inconnus ou absents, les types erronés, les quantités, les positions, les réponses multiples ou absentes des choix, les doublons et les dépassements de longueur.

Aucun fichier existant n’a été modifié. Aucune dépendance n’a été ajoutée.

## Choix d’architecture

- Le namespace App\AI\CourseGeneration isole le socle sans créer de couche Doctrine ni de service fournisseur.
- Le modèle contient une instance de Subject chargée côté serveur plutôt qu’un identifiant brut. Le contrôleur futur devra résoudre le subjectId reçu depuis le formulaire par SubjectRepository avant de construire les paramètres.
- Le validateur utilise le décodeur JSON natif et des contrôles explicites ; aucun package de schéma JSON n’a été ajouté.
- Les limites communes résident dans GenerationContract, pour éviter que les règles de paramètres et de réponse dérivent indépendamment.
- Les valeurs facultatives prévues par le contrat doivent apparaître dans le JSON avec null lorsqu’elles ne contiennent pas de valeur.
- Les textes techniques ont des plafonds propres au contrat. Seules certaines longueurs, notamment les titres de 150 caractères et le type de 50 caractères, correspondent déjà aux contraintes des entités.
- La validation structurelle ne cherche pas à déterminer si un texte est réellement en anglais ou en français.

## Vérifications exécutées

Toutes les commandes ont été exécutées dans le conteneur PHP 8.4.

- Tests ciblés du socle : 32 tests réussis, 35 assertions.
- Suite complète PHPUnit : 84 tests réussis, 286 assertions.
- PHPStan : aucune erreur.
- PHP-CS-Fixer en mode vérification : aucune correction requise.
- Lint du conteneur Symfony : réussi.
- Lint Twig : les 27 templates sont valides.
- git diff --check : réussi.

PHP-CS-Fixer affiche un avertissement informatif : l’analyse s’exécute sous PHP 8.4 tandis que composer.json déclare encore un minimum PHP >=8.2. Le contrôle de style passe malgré cet avertissement.

## Points restant hors périmètre

- Le futur contrôleur doit charger la Subject correspondant à l’identifiant reçu. Le socle reçoit une Subject existante, mais il n’ajoute pas encore de route ni de formulaire.
- Le calcul de la position du nouveau Course après les cours existants n’est pas implémenté, puisqu’aucun cours n’est créé dans cette étape.
- La règle de langue pour Anglais — exemples et phrases en anglais, explications pédagogiques en français — devra être incluse dans le prompt du futur fournisseur et revue dans l’interface d’approbation.
- La génération fournisseur, les appels HTTP, la prévisualisation, l’édition du brouillon et la sauvegarde après confirmation restent à développer.

Aucun commit ni push n’a été effectué.
