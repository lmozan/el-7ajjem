# Photos de profil de démonstration

- `client-01.jpg` à `client-09.jpg` : images générées par IA, issues de Pixabay
  (https://pixabay.com), sous la Pixabay Content License : utilisation gratuite,
  attribution non obligatoire. Recadrées en carré 512 × 512.
- `admin.jpg` : photo de profil de l'administrateur fournie par le propriétaire du projet.

Ces fichiers ne sont pas dans `public/` : ils passent par l'ImageUploader
(ré-encodage, nom UUID) comme n'importe quelle photo envoyée par un client.
