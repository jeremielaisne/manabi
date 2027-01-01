# Manabi – Intégration IA

## État actuel

Google Gemini via l’API Google AI Studio est utilisé pour générer une leçon à la fois. Le parcours est accessible aux administrateurs sur `/admin/lesson-generation`. Les classes de génération sont regroupées dans `app/src/AI/LessonGeneration/`; l’adaptateur HTTP commun se trouve dans `app/src/AI/GeminiContentGenerator.php`.

| Classe | Responsabilité |
|---|---|
| `LessonGenerationParameters` | Valide la matière, le thème et le niveau. |
| `GenerationLevel` | Représente les trois niveaux de génération par une enum PHP string-backed. |
| `LessonGenerationContract` | Centralise les limites et les types du contrat d’une leçon. |
| `GeminiContentGenerator` | Appel HTTP serveur à `generateContent`, limites de temps et de taille, erreurs fournisseur. |
| `LessonGenerationService` | Prépare les consignes et les paramètres, puis valide la réponse JSON. |
| `GeneratedLessonJsonValidator` | Vérifie strictement l’objet `lesson`, ses clés, ses types et ses longueurs. |
| `GeneratedLessonFactory` | Construit une seule entité `Lesson` et la rattache au cours choisi. |
| `LessonGenerationController` | Gère la génération, l’aperçu de session éditable et l’enregistrement confirmé. |

La génération individuelle d’exercices n’est pas implémentée. La page `/admin/exercise-generation` l’indique explicitement; aucun exercice n’est créé depuis cette page. Les exercices déjà enregistrés restent consultables, modifiables et corrigeables.

Les tests HTTP utilisent le client simulé Symfony et ne contactent pas Google. Un appel réel avec une clé et un modèle configurés n’a pas encore été vérifié.

## Configuration locale

Créer ou compléter `app/.env.local`, ignoré par Git :

```dotenv
GEMINI_API_KEY=remplacer_par_votre_cle_locale
GEMINI_MODEL=remplacer_par_le_nom_exact_du_modele
```

Créer et gérer la clé dans [Google AI Studio](https://aistudio.google.com/apikey). Dans AI Studio, choisir un modèle disponible pour le projet et reporter son identifiant exact dans `GEMINI_MODEL`; le dépôt ne fournit volontairement aucun identifiant par défaut. La clé reste côté serveur, dans l’en-tête `x-goog-api-key`, et n’est jamais transmise à Twig ou au JavaScript.

L’application utilise l’API REST `POST /v1beta/models/{model}:generateContent`. Elle envoie les règles pédagogiques comme `systemInstruction`, les paramètres comme contenu utilisateur et demande `application/json` via `generationConfig.responseMimeType`. Elle ne transmet pas de JSON Schema à Gemini : le contrat est vérifié localement. La requête borne l’attente à 180 secondes, sa durée totale à 240 secondes et la sortie à 8 000 jetons. Le corps reçu est limité avant traitement. Aucun nouvel essai automatique n’est effectué.

`GeneratedLessonJsonValidator` décode la sortie et vérifie intégralement le contrat avant qu’un résultat soit transmis au contrôleur. `LessonGenerationContract` centralise les limites et les types statiques utilisés par le code; il ne construit pas de schéma destiné au fournisseur.

Les consignes système Gemini et les messages d’erreur compréhensibles sont dans `translations/messages.fr.yaml` et `translations/messages.en.yaml`. Le service injecte les limites, le nom de matière, le niveau et la langue de sortie dans le prompt traduit; les deux versions imposent le même contrat.

## Contrat et parcours

La réponse doit contenir un objet `lesson` avec exactement les clés `title`, `introduction`, `content`, `examples` et `summary`. Les champs facultatifs sont présents avec la valeur `null` s’ils sont absents. La position et le slug sont déterminés côté serveur. Aucun exercice, QCM, identifiant ou lien Doctrine ne fait partie du contrat. Les champs inconnus ou absents, le JSON invalide et les sorties trop grandes sont rejetés.

Pour la matière Anglais, le contenu pédagogique est demandé en anglais. Pour les autres matières, il est demandé en français. Il s’agit d’une consigne de génération : le validateur structurel ne prouve pas l’exactitude pédagogique.

À `/admin/lesson-generation`, l’administrateur sélectionne une matière, saisit un thème et choisit un niveau. Après validation, le contrôleur conserve uniquement les données JSON en session et redirige vers un aperçu éditable. Les modifications sont validées à nouveau sans rappeler Gemini. Lors de la confirmation, la leçon est enregistrée dans le cours unique existant. S’il n’y a aucun cours, un conteneur est créé au même moment; s’il y en a plusieurs, l’administrateur doit en choisir un. Les entités Doctrine ne sont jamais sérialisées dans la session.

## Erreurs et limites

Les erreurs de configuration, d’authentification, de quota, de transport, de serveur, de refus, de réponse malformée ou incomplète et de dépassement de taille sont converties en erreurs applicatives compréhensibles. Les détails et corps de réponse du fournisseur ne sont pas affichés ni journalisés. Les sorties qui ne passent pas le validateur sont rejetées; aucun contenu partiel n’est sauvegardé.

Les coûts, quotas et disponibilité dépendent du compte AI Studio et du modèle choisi. La génération n’a pas encore été confirmée par un appel réel. La génération individuelle d’exercices, le tuteur IA, le suivi des résultats et les révisions personnalisées restent à développer.
