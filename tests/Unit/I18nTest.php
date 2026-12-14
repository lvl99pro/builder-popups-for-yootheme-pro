<?php

declare(strict_types=1);

use Popups\I18n;

/** Unescaped single-quoted PHP literals. @return list<string> */
function popupsLiterals(string $code): array
{
    preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $code, $matches);

    return array_map(static fn(string $s): string => stripcslashes($s), $matches[1]);
}

/** The text up to the parenthesis that closes the call (quotes respected). */
function popupsCallArguments(string $rest): string
{
    $depth = 1;
    $quote = false;
    for ($i = 0, $n = strlen($rest); $i < $n; $i++) {
        $c = $rest[$i];
        if ($quote) {
            $i += $c === '\\' ? 1 : 0;
            $quote = $c !== "'";
        } elseif ($c === "'") {
            $quote = true;
        } elseif ($c === '(' || $c === '[') {
            $depth++;
        } elseif (($c === ')' || $c === ']') && --$depth === 0) {
            return substr($rest, 0, $i);
        }
    }

    return $rest;
}

/**
 * Every English string the plugin shows: the element's labels, descriptions, option texts and
 * tab titles (read from the source, so the Joomla-only fields count too), the literals passed to
 * I18n::t(), the pick list field's this.$t() literals, and the admin pages' intro constants.
 *
 * @return list<string>
 */
function popupsSourceStrings(): array
{
    $root = dirname(__DIR__, 2) . '/modules';
    $element = (string) file_get_contents("{$root}/popups/elements/popups_popup/element.php");
    $strings = [];

    preg_match_all("/'(?:label|description|text|title)' => ('(?:[^'\\\\]|\\\\.)*')/", $element, $m);
    foreach ($m[1] as $literal) {
        $strings[] = popupsLiterals($literal)[0];
    }

    // Per-CMS texts: `? 'Joomla text'` / `: 'WordPress text',` on their own lines.
    preg_match_all("/^\\s*[?:] ('(?:[^'\\\\]|\\\\.)*'),?$/m", $element, $m);
    foreach ($m[1] as $literal) {
        $strings[] = popupsLiterals($literal)[0];
    }

    // Option texts: `'Visible text' => 'value',` (keys starting with a capital letter).
    preg_match_all("/^\\s*('[A-Z](?:[^'\\\\]|\\\\.)*') => '[a-z-]+',$/m", $element, $m);
    foreach ($m[1] as $literal) {
        $strings[] = popupsLiterals($literal)[0];
    }

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        foreach (file($file->getPathname()) ?: [] as $line) {
            $start = strpos($line, 'I18n::t(');
            if ($start !== false) {
                $literals = popupsLiterals(popupsCallArguments(substr($line, $start + 8)));
                // Skip placeholder names such as '%title%' and non-text arguments.
                $strings = [...$strings, ...array_filter($literals, static fn(string $s): bool => preg_match('/^%\w+%$|^<|^$/', $s) !== 1)];
            }
        }
    }

    // The live pick list field (assets/picker.js): its this.$t('…') literals.
    preg_match_all('/\$t\(\x27([^\x27]*)\x27\)/', (string) file_get_contents("{$root}/popups/assets/picker.js"), $m);
    $strings = [...$strings, ...$m[1]];

    foreach ([Popups\WordPress\AdminPage::class, Popups\Joomla\AdminPage::class] as $class) {
        $strings[] = (string) (new ReflectionClassConstant($class, 'INTRO'))->getValue();
    }
    $strings[] = (string) (new ReflectionClassConstant(Popups\WordPress\AdminPage::class, 'WELCOME'))->getValue();

    // Shared with YOOtheme's own files, which already translate them.
    $yootheme = ['Popup', 'Width', 'Default', 'Roles', 'Content', 'Settings', 'Advanced', 'Hours'];

    return array_values(array_diff(array_unique($strings), $yootheme));
}

/** @return list<string> */
function popupsLocales(): array
{
    return array_map(static fn(string $f): string => basename($f, '.json'), glob(I18n::directory() . '/*.json') ?: []);
}

it('ships Brazilian Portuguese, German, Spanish and French', function () {
    expect(popupsLocales())->toContain('pt_BR', 'de_DE', 'es_ES', 'fr_FR');
});

it('ships the Joomla language files with the same keys as en-GB', function () {
    $dir = dirname(__DIR__, 2) . '/build/joomla/language';
    foreach (['plg_system_popups.ini', 'plg_system_popups.sys.ini'] as $file) {
        $reference = array_keys(parse_ini_file("{$dir}/en-GB/{$file}") ?: []);
        foreach (['pt-BR', 'de-DE', 'es-ES', 'fr-FR'] as $tag) {
            expect(array_keys(parse_ini_file("{$dir}/{$tag}/{$file}") ?: []))->toBe($reference);
        }
    }
});

it('translates every string the plugin shows', function (string $locale) {
    $missing = array_values(array_diff(popupsSourceStrings(), array_keys(I18n::strings($locale))));

    expect($missing)->toBe([]);
})->with(popupsLocales());

it('keeps no stale keys', function (string $locale) {
    $stale = array_values(array_diff(array_keys(I18n::strings($locale)), popupsSourceStrings(), ['Close']));

    expect($stale)->toBe([]);
})->with(popupsLocales());

it('keeps placeholders and markup in every translation', function (string $locale) {
    $shape = static function (string $s): array {
        preg_match_all('/%\w+%|<\/?\w+/', $s, $m);
        sort($m[0]);

        return $m[0];
    };

    foreach (I18n::strings($locale) as $english => $translated) {
        expect($shape($translated))->toBe($shape($english), "{$locale}: {$english}");
    }
})->with(popupsLocales());

it('translates with parameters and falls back to English', function () {
    expect(I18n::t('Popup: %label%', ['%label%' => 'Offer'], 'pt_BR'))->toBe('Pop-up: Offer')
        ->and(I18n::t('Close', [], 'pt_BR'))->toBe('Fechar')
        ->and(I18n::t('Close', [], 'de_DE'))->toBe('Schließen')
        ->and(I18n::t('Close', [], 'es_ES'))->toBe('Cerrar')
        ->and(I18n::t('Close', [], 'fr_FR'))->toBe('Fermer')
        ->and(I18n::t('Close', [], 'it_IT'))->toBe('Close')
        ->and(I18n::t('Not translated', [], 'pt_BR'))->toBe('Not translated');
});

it('rejects locale names that are not plain codes', function () {
    expect(I18n::file('../pt_BR'))->toBeNull()
        ->and(I18n::file('pt_BR'))->not->toBeNull();
});

it('reads site overrides after the bundled file, and their strings win', function () {
    $dir = sys_get_temp_dir() . '/popups-i18n-' . bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents("{$dir}/pt_BR.json", json_encode(['Close' => 'Sair', 'Extra' => 'Mais']));
    file_put_contents("{$dir}/it_IT.json", json_encode(['Close' => 'Chiudi', 'Bad' => ['x']]));

    try {
        I18n::addDirectory($dir . '/');
        I18n::addDirectory($dir);

        expect(I18n::files('pt_BR'))->toBe([I18n::directory() . '/pt_BR.json', "{$dir}/pt_BR.json"])
            ->and(I18n::files('it_IT'))->toBe(["{$dir}/it_IT.json"])
            ->and(I18n::files('../pt_BR'))->toBe([])
            ->and(I18n::t('Close', [], 'pt_BR'))->toBe('Sair')
            ->and(I18n::t('Extra', [], 'pt_BR'))->toBe('Mais')
            ->and(I18n::t('Popup: %label%', ['%label%' => 'Offer'], 'pt_BR'))->toBe('Pop-up: Offer')
            ->and(I18n::t('Close', [], 'it_IT'))->toBe('Chiudi')
            ->and(I18n::strings('it_IT'))->toBe(['Close' => 'Chiudi']);
    } finally {
        I18n::reset();
        array_map('unlink', glob("{$dir}/*.json") ?: []);
        rmdir($dir);
    }

    expect(I18n::t('Close', [], 'pt_BR'))->toBe('Fechar');
});
