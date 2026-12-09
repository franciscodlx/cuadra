<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="description" content="Cuadra: cuentas compartidas, regalos, talleres, cobranza y comidas patrocinadas. Cada lugar se confirma cuando el pago CoDi llega.">
    <title>Cuadra</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'><rect x='1' y='1' width='6' height='6' fill='%231d3fa5'/><rect x='9' y='1' width='6' height='6' fill='%231d3fa5'/><rect x='1' y='9' width='6' height='6' fill='%231d3fa5'/><rect x='9.5' y='9.5' width='5' height='5' fill='none' stroke='%231d3fa5'/></svg>">
    <script type="application/json" id="cuadra-boot">@json($boot)</script>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/main.tsx'])
</head>
<body>
    <a class="skip-link" href="#contenido">Saltar al contenido</a>
    <div id="root"></div>
    <noscript>Cuadra necesita JavaScript para mostrar la bolsa en vivo.</noscript>
</body>
</html>
