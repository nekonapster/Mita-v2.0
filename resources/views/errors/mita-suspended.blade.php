<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $message }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem;
            box-sizing: border-box; background: #0f172a; color: #f1f5f9; font-family: system-ui, sans-serif; }
        main { width: min(100%, 32rem); text-align: center; }
        h1 { font-size: clamp(1.4rem, 4vw, 2rem); line-height: 1.25; }
    </style>
</head>
<body>
    <main>
        <h1>{{ $message }}</h1>
    </main>
</body>
</html>
