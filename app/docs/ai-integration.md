# Manabi – Intégration IA

## État actuel

Manabi utilise Google Gemini via l’API Google AI Studio pour son premier parcours de génération. Le code est regroupé dans `app/src/AI/CourseGeneration/` :

| Classe | Responsabilité |
|---|---|
| `GenerationParameters` | Paramètres et contraintes Symfony : matière, thème, niveau, nombre de leçons et de QCM. |
| `GenerationContract` | Valeurs admises, limites et types PHPStan du contrat de sortie indépendant du fournisseur. |
| `GeminiContentGenerator` | Appel HTTP serveur à `generateContent`, extraction de la réponse, limites de temps et de taille, erreurs fournisseur. |
| `CourseGenerationService` | Vérifie les paramètres, prépare consignes et données, puis valide la sortie JSON normalisée. |
| `GeneratedCourseJsonValidator` | Décode et vérifie strictement les données non fiables reçues : clés, types, tailles, quantités, positions et cohérence des QCM. |
| `GeneratedCourseFactory` | Construit un graphe `Course → Lesson → Exercise` en mémoire; aucune persistance n’est réalisée par le flux actuel. |

Les tests HTTP utilisent le client simulé Symfony et ne contactent pas Google. Un appel réel avec une clé et un modèle configurés n’a pas encore été vérifié.

## Configuration locale

Créer ou compléter `app/.env.local`, ignoré par Git :

```dotenv
GEMINI_API_KEY=remplacer_par_votre_cle_locale
GEMINI_MODEL=remplacer_par_le_nom_exact_du_modele
```

Créer et gérer la clé dans [Google AI Studio](https://aistudio.google.com/apikey). Dans AI Studio, choisir un modèle disponible pour le projet et reporter son identifiant exact dans `GEMINI_MODEL`; le dépôt ne fournit volontairement aucun identifiant par défaut. La clé reste côté serveur, dans l’en-tête `x-goog-api-key`, et n’est jamais transmise à Twig ou au JavaScript.

L’application utilise l’API REST `POST /v1beta/models/{model}:generateContent`. Elle envoie les règles pédagogiques comme `systemInstruction`, les paramètres comme contenu utilisateur et demande `application/json` via `generationConfig.responseMimeType`. Elle ne transmet pas de JSON Schema à Gemini : le contrat est vérifié localement. La requête borne l’attente à 180 secondes, sa durée totale à 240 secondes et la sortie à 8 000 jetons. Le corps reçu est limité avant traitement. Aucun nouvel essai automatique n’est effectué.

`GeneratedCourseJsonValidator` décode la sortie et vérifie intégralement le contrat avant qu’un résultat soit transmis au contrôleur. `GenerationContract` centralise les limites et les types statiques utilisés par le code; il ne construit pas de schéma destiné au fournisseur.

## Contrat et parcours

Le contrat exige un objet `course` et le nombre exact de `lessons` demandé. Les leçons et exercices ont des positions séquentielles. Chaque exercice est un QCM `multiple_choice`, avec 3 à 5 choix distincts et une seule bonne réponse présente parmi eux. Les champs et longueurs sont définis dans `GenerationContract`; les champs inconnus ou absents, le JSON invalide, les sorties trop grandes et toute incohérence sont rejetés.

Pour la matière Anglais, les exemples et phrases d’exercice sont demandés en anglais, avec des explications en français. Pour les autres matières, le contenu et les explications sont demandés en français. Ce sont des exigences de consigne et de revue pédagogique : le validateur structurel ne prouve pas l’exactitude grammaticale ou pédagogique.

À `/admin/course-generation`, l’administrateur configure puis lance une génération. `CourseGenerationService` utilise directement `GeminiContentGenerator` pour l’échange HTTP, puis transmet la sortie au validateur strict. Après validation, le contrôleur conserve le brouillon sous forme de tableaux de données dans la session et redirige vers la prévisualisation. `GeneratedCourseFactory` reconstruit le graphe `Course → Lesson → Exercise` en mémoire à chaque requête; les entités Doctrine ne sont pas sérialisées dans la session. Le formulaire de prévisualisation permet de modifier le cours, les leçons et les exercices. Chaque soumission est vérifiée à nouveau par `GeneratedCourseJsonValidator`; un contenu invalide n’écrase pas le brouillon conservé. Aucun `persist()` ni `flush()` n’est appelé. La modification ne relance pas Gemini.

## Erreurs et limites

Les erreurs de configuration, d’authentification, de quota, de transport, de serveur, de refus, de réponse malformée ou incomplète et de dépassement de taille sont converties en erreurs applicatives compréhensibles. Les détails et corps de réponse du fournisseur ne sont pas affichés ni journalisés. Les sorties qui ne passent pas le validateur sont rejetées; aucun contenu partiel n’est sauvegardé.

Les coûts, quotas et disponibilité dépendent du compte AI Studio et du modèle choisi. La génération n’a pas encore été confirmée par un appel réel. La sauvegarde après confirmation explicite reste à développer. Le tuteur IA, le suivi des résultats et les révisions personnalisées sont des étapes futures.
