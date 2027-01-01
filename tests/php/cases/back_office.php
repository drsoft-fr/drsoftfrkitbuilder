<?php

declare(strict_types=1);

/*
 * What PrestaShop does not check by itself in the back office pages. Loaded by run.php.
 */

// PrestaShop lets an action without @AdminSecurity through: every action must have one, and an
// action that writes must ask for more than "read" (specification §9.7).
$permissions = [];

foreach (glob($root . '/src/UI/Admin/Controller/*Controller.php') as $file) {
    $code = (string) file_get_contents($file);
    $class = basename($file, '.php');
    $check(str_contains($code, 'use PrestaShopBundle\Security\Annotation\AdminSecurity;'), "$class must import the annotation.");
    preg_match_all('~(/\*\*(?:(?!\*/).)*\*/)?\s*(?:final )?public function (\w+)\(~s', $code, $methods, PREG_SET_ORDER);

    foreach ($methods as [, $comment, $method]) {
        if ('__construct' === $method) {
            continue;
        }

        $found = preg_match('/@AdminSecurity\("([^"]+)"/', $comment, $expression);
        $check(1 === $found, "$class::$method must check a permission.");
        preg_match_all("/is_granted\('(\w+)', request\.get\('_legacy_controller'\)\)/", $expression[1], $rights);
        $permissions["$class::$method"] = $rights[1];
    }
}

// POST only because the model is too long for an address: nothing is written.
$readByPost = ['ModelApiController::checkAction'];
$routes = 0;

foreach (glob($root . '/config/admin/routes/*.yml') as $file) {
    foreach (preg_split('/\n(?=\w)/', trim((string) file_get_contents($file))) as $route) {
        $name = strtok($route, ':');
        $check(1 === preg_match('/_legacy_controller: AdminDrSoftFrKitBuilder\w+/', $route), "$name must name the tab that holds its permissions.");
        $check(1 === preg_match('/methods: \[ (GET|POST) \]/', $route, $method), "$name must accept one method.");

        if (1 !== preg_match('/_controller: DrSoftFr\\\\.*\\\\(\w+::\w+)/', $route, $action)) {
            $check(str_contains($route, 'CommonController::searchGridAction'), "$name must use an action of the module, or the search of PrestaShop.");
            continue;
        }

        ++$routes;
        $rights = $permissions[$action[1]] ?? [];
        $check([] !== $rights, "$name must lead to an action with a permission.");
        $check('GET' === $method[1] || !in_array('read', $rights, true) || in_array($action[1], $readByPost, true), "$name writes: the right to read is not enough.");
    }
}

$check($routes === count($permissions), 'Every action must have one route.');

// The grid script, its definition, its data and its filters must name the same grid.
$services = (string) file_get_contents($root . '/config/admin/services.yml');

foreach (['kit' => 'Kit', 'model' => 'KitModel'] as $name => $class) {
    $gridId = 'drsoft_fr_kit_builder_' . $name;
    $check(str_contains((string) file_get_contents("$root/src/UI/Admin/Grid/Definition/Factory/{$class}GridDefinitionFactory.php"), "GRID_ID = '$gridId'"), "Grid ID of the definition: $gridId.");
    $check(str_contains((string) file_get_contents("$root/src/UI/Admin/Grid/Filters/{$class}Filters.php"), "{$class}GridDefinitionFactory::GRID_ID"), "Grid ID of the filters: $gridId.");
    $check(str_contains($services, "- '$gridId'"), "Grid ID of the data: $gridId.");
    $check(str_contains((string) file_get_contents("$root/_dev/src/js/admin/$name/index.js"), "initGrid('$gridId')"), "Grid ID of the script: $gridId.");
    $check(str_contains((string) file_get_contents($root . '/_dev/vite.config.js'), "src/js/admin/$name/index.js"), "The script of the grid $gridId must be built.");
}

// Every service and every class that services.yml names exists, with the right number of arguments.
preg_match_all('/^  (\S+):\n(.*?)(?=^  \S|\z)/ms', substr($services, (int) strpos($services, "\n  drsoft_fr")), $declared, PREG_SET_ORDER);
$common = (string) file_get_contents($root . '/config/common.yml');

foreach ($declared as [, $id, $body]) {
    preg_match_all("/'@(drsoft_fr\.[\w.]+)'/", $body, $used);

    foreach ($used[1] as $service) {
        $check(str_contains($services . $common, "  $service:"), "$id uses an unknown service: $service.");
    }

    $class = 1 === preg_match('/class: (\S+)/', $body, $found) ? $found[1] : $id;
    $file = $root . '/src/' . str_replace(['DrSoftFr\Module\KitBuilder\\', '\\'], ['', '/'], $class) . '.php';

    if (!str_starts_with($class, 'DrSoftFr\\')) {
        continue;
    }

    $check(is_file($file), "$id names an unknown class.");
    $arguments = preg_match_all('/^      - [\'"%@]/m', strstr($body, "arguments:\n") ?: '');

    // Without a constructor, the class takes the arguments of its PrestaShop parent.
    if (1 !== preg_match('/function __construct\((.*?)\)\s*\{/s', (string) file_get_contents($file), $constructor)) {
        continue;
    }

    $expected = preg_match_all('/\$\w+(?!\s*=)\b/', $constructor[1]);
    $check($arguments === $expected, "$id gives $arguments arguments, $expected expected.");
}

// Every text of the kits pages has a translation that keeps its values.
$translations = [];

foreach (simplexml_load_file($root . '/translations/fr-FR/ModulesDrsoftfrkitbuilderAdmin.fr-FR.xlf')->file->body->{'trans-unit'} as $unit) {
    $translations[(string) $unit->source] = (string) $unit->target;
}

$texts = [];

foreach (['Controller/KitController.php', 'Grid/Definition/Factory/KitGridDefinitionFactory.php', 'Presenter/KitPresenter.php', 'View/kit/index.html.twig', 'View/kit/new.html.twig', 'View/kit/edit.html.twig'] as $file) {
    preg_match_all("/(?:translate\(|Exception => |default => |'\w+' => )'([A-Z][^']+)'|'([^']+)'\|trans(?!\(\{\}, 'Admin)/", (string) file_get_contents("$root/src/UI/Admin/$file"), $found);
    $texts = [...$texts, ...array_filter($found[1]), ...array_filter($found[2])];
}

$check(count(array_unique($texts)) > 35, 'The texts of the kits pages must be found.');

foreach (array_unique($texts) as $text) {
    if (in_array($text, ['Y-m-d H:i'], true)) {
        continue;
    }

    $check(isset($translations[$text]), "No French translation for: $text");
    preg_match_all('/%\w+%/', $text, $expected);
    preg_match_all('/%\w+%/', $translations[$text], $actual);
    $check($expected[0] === $actual[0], "The translation must keep the values of: $text");
}
