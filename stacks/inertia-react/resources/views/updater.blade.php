<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NativePHP plugins via Inertia + React</title>
    @vite('stacks/inertia-react/resources/js/app.tsx')
</head>
<body>
    {{-- What inertia-laravel's @inertia emits. The demo does not install the PHP
         adapter, so the page object is written into the root element here. --}}
    <div id="root" data-page="{{ json_encode(['component' => 'Updater', 'props' => (object) [], 'url' => '/stacks/inertia-react', 'version' => null]) }}"></div>
</body>
</html>
