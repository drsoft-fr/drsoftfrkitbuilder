<?php

declare(strict_types=1);

/*
 * Model editor: its texts and the JSON it exchanges with the server. Loaded by run.php.
 */

use DrSoftFr\Module\KitBuilder\Application\Normalizer\KitModelNormalizer;
use DrSoftFr\Module\KitBuilder\Domain\Formula\FormulaError;
use DrSoftFr\Module\KitBuilder\Domain\ValueObject\Issue\IssueCode;
use DrSoftFr\Module\KitBuilder\UI\Admin\Presenter\ModelEditorPresenter;

// Texts used by the Vue application = texts sent by the server, all translated.
$used = [];
$sources = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/_dev/src', FilesystemIterator::SKIP_DOTS));

foreach ($sources as $file) {
    if (in_array($file->getExtension(), ['js', 'vue'], true)) {
        preg_match_all("/\\\$t\(\s*'([^']+)'/", (string) file_get_contents($file->getPathname()), $calls);
        $used = array_merge($used, $calls[1]);
    }
}

$used = array_values(array_unique($used));
sort($used);
$sent = ModelEditorPresenter::TEXTS;
sort($sent);
$check(array_diff($used, $sent) === [], 'Texts missing from ModelEditorPresenter::TEXTS: ' . implode(' | ', array_diff($used, $sent)));
$check(array_diff($sent, $used) === [], 'Texts that the editor no longer uses: ' . implode(' | ', array_diff($sent, $used)));

$translations = [];

foreach (simplexml_load_file($root . '/translations/fr-FR/ModulesDrsoftfrkitbuilderAdmin.fr-FR.xlf')->file->body->{'trans-unit'} as $unit) {
    $check((string) $unit['id'] === md5((string) $unit->source), 'Wrong ID for the text: ' . $unit->source);
    $translations[(string) $unit->source] = (string) $unit->target;
}

$texts = $sent;

// Every problem a model alone can have has a text. The others belong to the preview of a kit.
$ofKit = array_search(IssueCode::QuantityNotWhole, IssueCode::cases(), true);

foreach (array_merge(array_slice(IssueCode::cases(), 0, $ofKit), FormulaError::cases()) as $code) {
    $check(null !== ModelEditorPresenter::message($code->value), "No text for the problem {$code->value}.");
    $texts[] = ModelEditorPresenter::message($code->value);
    $texts[] = ModelEditorPresenter::message($code->value, true);
}

// Texts written as they are in the controllers and in the presenter.
foreach (['Controller/ModelController', 'Controller/ModelApiController', 'Controller/ModelFileController', 'Controller/ModelActionTrait', 'Presenter/ModelEditorPresenter'] as $class) {
    $code = (string) file_get_contents("$root/src/UI/Admin/$class.php");
    preg_match_all("/(?:translate\(|failure\(|Exception => |\['\w+', )'([^']+ [^']+)'/", $code, $found);
    $texts = array_merge($texts, $found[1]);
}

foreach (array_unique($texts) as $text) {
    if ('' === trim((string) preg_replace('/%\w+%/', '', $text), ' ,')) {
        continue; // Only values, no word to translate.
    }

    $check(isset($translations[$text]), "No French translation for: $text");
    preg_match_all('/%\w+%/', $text, $expected);
    preg_match_all('/%\w+%/', $translations[$text], $actual);
    sort($expected[0]);
    sort($actual[0]);
    $check($expected[0] === $actual[0], "The translation must keep the values of: $text");
}

// JavaScript sorts the keys that are whole numbers: a model that comes back unchanged is the same.
$normalizer = new KitModelNormalizer();
$data = require __DIR__ . '/../fixtures/model.php';
$data['lines'][0]['resolver'] = ['type' => 'table', 'attributeGroupIds' => [2, 1], 'cells' => [
    ['attributeIds' => [2 => 21, 1 => 11], 'productId' => 101, 'combinationId' => null],
]];
$stored = json_encode($normalizer->normalize($normalizer->denormalize($data)));
$data['lines'][0]['resolver']['cells'][0]['attributeIds'] = [1 => 11, 2 => 21];
$check($stored === json_encode($normalizer->normalize($normalizer->denormalize($data))), 'The order of the attribute IDs must not change the JSON.');
$check(str_contains((string) $stored, '"attributeIds":{"1":11,"2":21}'), 'Attribute IDs are written in order.');
