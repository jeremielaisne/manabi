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

Les paramètres techniques ont des valeurs par défaut non secrètes dans `app/.env` et peuvent être surchargés par l’environnement ou `app/.env.local` :

| Variable | Valeur par défaut | Rôle |
|---|---:|---|
| `GEMINI_API_BASE_URL` | `https://generativelanguage.googleapis.com/v1beta/models/` | URL de base de l’API |
| `GEMINI_TIMEOUT` | `180` | Délai d’attente HTTP en secondes |
| `GEMINI_MAX_DURATION` | `240` | Durée totale maximale de la requête en secondes |
| `GEMINI_MAX_RESPONSE_BYTES` | `2565536` | Taille maximale de la réponse de succès |
| `GEMINI_MAX_ERROR_RESPONSE_BYTES` | `65536` | Taille maximale lue pour une réponse d’erreur |
| `GEMINI_MAX_OUTPUT_TOKENS` | `8000` | Nombre maximal de jetons demandé |
| `GEMINI_DAILY_LIMIT` | `20` | Nombre maximal d’appels autorisés par jour |

Symfony injecte ces valeurs dans `GeminiContentGenerator` et convertit les paramètres numériques en entiers. La clé réelle `GEMINI_API_KEY` ne doit être définie que dans `app/.env.local`, l’environnement ou un gestionnaire de secrets; ne jamais l’ajouter au `.env` versionné.

Chaque requête autorisée réserve atomiquement un appel avant l’envoi HTTP. Les échecs du fournisseur et les réponses invalides restent comptabilisés. La consommation est enregistrée en base par date civile `Europe/Paris`; chaque jour dispose de son propre compteur et l’historique est conservé. Une réservation refusée à la limite ne déclenche aucune requête Gemini. La migration Doctrine crée la table `gemini_daily_usage`; elle doit être appliquée après revue avec la procédure de migration décrite dans le guide de développement.

L’application utilise l’API REST `POST /v1beta/models/{model}:generateContent`. Elle envoie les règles pédagogiques comme `systemInstruction`, les paramètres comme contenu utilisateur et demande `application/json` via `generationConfig.responseMimeType`. Elle ne transmet pas de JSON Schema à Gemini : le contrat est vérifié localement. Aucun nouvel essai automatique n’est effectué.

`GeneratedLessonJsonValidator` décode la sortie et vérifie intégralement le contrat avant qu’un résultat soit transmis au contrôleur. `LessonGenerationContract` centralise les limites et les types statiques utilisés par le code; il ne construit pas de schéma destiné au fournisseur.

Les consignes système Gemini et les messages d’erreur compréhensibles sont dans `translations/messages.fr.yaml` et `translations/messages.en.yaml`. Le service injecte les limites, le nom de matière et le niveau dans le prompt traduit; la langue de l’interface ne détermine pas la langue pédagogique.

## Contrat et parcours

La réponse doit contenir un objet `lesson` avec exactement les clés `title`, `introduction`, `content`, `examples` et `summary`. Les champs facultatifs sont présents avec la valeur `null` s’ils sont absents. La position et le slug sont déterminés côté serveur. Aucun exercice, QCM, identifiant ou lien Doctrine ne fait partie du contrat. Les champs inconnus ou absents, le JSON invalide et les sorties trop grandes sont rejetés.

Les explications pédagogiques et les champs de leçon sont toujours demandés en français. Pour les langues étrangères, les exemples sont écrits dans la langue étudiée et accompagnés de leur traduction française; les instructions précisent aussi l’écriture japonaise et le romaji lorsque cela est pertinent. Pour les autres matières, les exemples restent en français. Il s’agit de consignes de génération : le validateur structurel ne prouve pas l’exactitude pédagogique.

À `/admin/lesson-generation`, l’administrateur sélectionne une matière puis un cours associé, ou choisit de saisir le nom d’un nouveau cours, avant de fournir thème et niveau. Les cours proposés sont filtrés selon la matière et le choix est revérifié côté serveur. Après validation, le contrôleur conserve les données JSON et le choix de cours en session puis redirige vers un aperçu éditable. Les modifications sont validées à nouveau sans rappeler Gemini. Lors de la confirmation, une éventuelle nouvelle entité `Course` et la `Lesson` sont enregistrées ensemble; aucun cours n’est créé si la génération échoue ou si l’aperçu est abandonné. Les entités Doctrine ne sont jamais sérialisées dans la session.

## Erreurs et limites

Les erreurs de configuration, d’authentification, de quota, de transport, de serveur, de refus, de réponse malformée ou incomplète et de dépassement de taille sont converties en erreurs applicatives compréhensibles. Les détails et corps de réponse du fournisseur ne sont pas affichés ni journalisés. Les sorties qui ne passent pas le validateur sont rejetées; aucun contenu partiel n’est sauvegardé.

Les exceptions portent une catégorie technique `ContentGenerationErrorCategory` (`App\Enum`) et un message traduit au moment où elles sont créées. Les logs du contrôleur conservent la catégorie et les métadonnées techniques utiles, sans contenu généré ni secret.

Les coûts, quotas et disponibilité dépendent du compte AI Studio et du modèle choisi. La génération n’a pas encore été confirmée par un appel réel. La génération individuelle d’exercices, le tuteur IA, le suivi des résultats et les révisions personnalisées restent à développer.
