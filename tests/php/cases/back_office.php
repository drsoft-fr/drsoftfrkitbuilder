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
$gridId = 'drsoft_fr_kit_builder_model';
$check(str_contains((string) file_get_contents($root . '/src/UI/Admin/Grid/Definition/Factory/KitModelGridDefinitionFactory.php'), "GRID_ID = '$gridId'"), 'Grid ID of the definition.');
$check(str_contains((string) file_get_contents($root . '/config/admin/services.yml'), "- '$gridId'"), 'Grid ID of the data.');
$check(str_contains((string) file_get_contents($root . '/_dev/src/js/admin/model/index.js'), "Grid('$gridId')"), 'Grid ID of the script.');
