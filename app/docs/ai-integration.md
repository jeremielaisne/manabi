# Manabi – Intégration IA

## État actuel

Manabi utilise Google Gemini via l’API Google AI Studio pour son premier parcours de génération. Le code est regroupé dans `app/src/AI/CourseGeneration/` :

| Classe | Responsabilité |
|---|---|
| `GenerationParameters` | Paramètres et contraintes Symfony : matière, thème, niveau, nombre de leçons et de QCM. |
| `GenerationContract` | Valeurs admises, limites et schéma de sortie structuré indépendant du fournisseur. |
| `GeminiContentGenerator` | Appel HTTP serveur à `generateContent`, extraction de la réponse, limites de temps et de taille, erreurs fournisseur. |
| `StructuredContentGenerator` | Frontière minimale entre le service métier et l’adaptateur fournisseur. |
| `CourseGenerationService` | Vérifie les paramètres, prépare consignes et données, puis valide la sortie normalisée. |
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

L’application utilise l’API REST `POST /v1beta/models/{model}:generateContent`. Elle envoie les règles pédagogiques comme `systemInstruction`, les paramètres comme contenu utilisateur, et demande `application/json` avec `generationConfig.responseJsonSchema`. La requête borne l’attente à 180 secondes, sa durée totale à 240 secondes et la sortie à 24 000 jetons. Le corps reçu est limité avant traitement. Aucun nouvel essai automatique n’est effectué.

Gemini reçoit le schéma structuré dérivé de `GenerationContract`, mais la documentation Google indique que certaines contraintes de JSON Schema, notamment les longueurs de chaînes et l’unicité des éléments, ne sont pas garanties par le décodage structuré. `GeneratedCourseJsonValidator` demeure donc obligatoire et vérifie intégralement le contrat avant qu’un résultat soit transmis au contrôleur.

## Contrat et parcours

Le contrat exige un objet `course` et le nombre exact de `lessons` demandé. Les leçons et exercices ont des positions séquentielles. Chaque exercice est un QCM `multiple_choice`, avec 3 à 5 choix distincts et une seule bonne réponse présente parmi eux. Les champs et longueurs sont définis dans `GenerationContract`; les champs inconnus ou absents, le JSON invalide, les sorties trop grandes et toute incohérence sont rejetés.

Pour la matière Anglais, les exemples et phrases d’exercice sont demandés en anglais, avec des explications en français. Pour les autres matières, le contenu et les explications sont demandés en français. Ce sont des exigences de consigne et de revue pédagogique : le validateur structurel ne prouve pas l’exactitude grammaticale ou pédagogique.

À `/admin/course-generation`, l’administrateur configure puis lance une génération. `CourseGenerationService` délègue l’échange HTTP au contrat `StructuredContentGenerator`; il ne connaît donc pas les détails HTTP de Gemini. Le contrôleur ne dépend pas du fournisseur. La sortie normalisée est actuellement utilisée pour signaler le succès : il n’y a pas encore de prévisualisation, d’édition, de brouillon conservé, ni de sauvegarde. Une requête GET ne contacte pas le fournisseur. `GeneratedCourseFactory` n’est pas appelé dans ce parcours.

## Erreurs et limites

Les erreurs de configuration, d’authentification, de quota, de transport, de serveur, de refus, de réponse malformée ou incomplète et de dépassement de taille sont converties en erreurs applicatives compréhensibles. Les détails et corps de réponse du fournisseur ne sont pas affichés ni journalisés. Les sorties qui ne passent pas le validateur sont rejetées; aucun contenu partiel n’est sauvegardé.

Les coûts, quotas et disponibilité dépendent du compte AI Studio et du modèle choisi. La génération n’a pas encore été confirmée par un appel réel. Les écrans de prévisualisation/édition puis la sauvegarde après confirmation explicite restent à développer. Le tuteur IA, le suivi des résultats et les révisions personnalisées sont des étapes futures.
