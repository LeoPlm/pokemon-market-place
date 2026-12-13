{{-- Pages d'erreur (tâche n° 35). Autonomes : ni base de données, ni session, ni CSS compilé, pour s'afficher même
     quand c'est justement l'un d'eux qui est en panne. Le détail technique n'est jamais montré. --}}
<!DOCTYPE html>
<html lang="fr">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>{{ $title }} · {{ config('app.name') }}</title>
  <style>
    body {
      margin: 0;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      padding: 24px;
      box-sizing: border-box;
      text-align: center;
      background: #f0fdfa;
      color: #0f172a;
      font-family: Inter, system-ui, sans-serif;
    }

    p {
      color: #475569;
      max-width: 28rem;
      line-height: 1.5;
    }

    .code {
      margin: 0;
      color: #0f766e;
      font: 700 56px "Space Grotesk", system-ui, sans-serif;
    }

    h1 {
      margin: 8px 0 0;
      font: 700 26px "Space Grotesk", system-ui, sans-serif;
    }

    a {
      display: inline-block;
      margin-top: 12px;
      padding: 10px 20px;
      border-radius: 8px;
      background: #0f766e;
      color: #fff;
      font-weight: 600;
      text-decoration: none;
    }
  </style>
</head>

<body>
  <main>
    <p class="code">{{ $code }}</p>
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>
    <a href="/">Retour à l'accueil</a>
  </main>
</body>

</html>
