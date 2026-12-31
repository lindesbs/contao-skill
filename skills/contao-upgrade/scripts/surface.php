<?php

/*
 * Lists what other people may rely on in a bundle, or compares two states of it.
 *
 * Usage: php surface.php <bundle>            prints the list
 *        php surface.php <old> <new>         prints what is gone (-) and new (+), exit code 1 if something is gone
 *
 * It runs the DCA files and config.php of the bundle with stand-ins for all classes, and only reads everything else. So
 * do not use it on code you do not trust. It does not see: insert tags of a replaceInsertTags hook, template variables with
 * a computed name or passed as an array, and palettes changed with the PaletteManipulator. Check those by hand.
 * Settings and template variables are listed by name, without the place where they belong.
 */

declare(strict_types=1);

const ARRAYS = [
    'TL_CTE' => 'content element', 'FE_MOD' => 'front end module', 'BE_MOD' => 'back end module',
    'BE_FFL' => 'back end widget', 'TL_FFL' => 'form field', 'TL_MODELS' => 'model', 'TL_PTY' => 'page type',
];
const ATTRIBUTES = [
    'ContentElement' => 'content element', 'FrontendModule' => 'front end module', 'Page' => 'page type',
    'InsertTag' => 'insert tag', 'BlockInsertTag' => 'insert tag', 'InsertTagFlag' => 'insert tag flag', 'Command' => 'command',
];

/** @return list<PhpToken> */
function tokens(string $code, bool $comments = false): array
{
    $skip = $comments ? [T_WHITESPACE, T_COMMENT] : [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];

    return array_values(array_filter(PhpToken::tokenize($code), static fn ($t) => !$t->is($skip)));
}

function text(array $tokens): string
{
    $text = '';

    foreach ($tokens as $i => $token) {
        // ?int and int|null are the same type, and a trailing comma changes nothing
        if ($token->is('?') || ($token->is(',') && ($tokens[$i + 1] ?? null)?->is([')', ']']))) {
            continue;
        }

        $text .= (preg_match('/[\w$]$/', $text) && preg_match('/^[\w$\\\\\'"]/', $token->text) ? ' ' : '').$token->text;
        $text .= $i && $tokens[$i - 1]->is('?') ? '|null' : '';
    }

    return str_replace('=array()', '=[]', $text);
}

/** Runs a DCA file or config.php with stand-ins for Contao and prints the resulting arrays as JSON. */
function run(string $file): never
{
    // Constants the file uses, so that the stand-ins have them
    preg_match_all('/(\w+)::([A-Z][A-Z\d_]*)\b/', file_get_contents($file), $all, PREG_SET_ORDER);
    $constants = [];

    foreach ($all as [, $class, $constant]) {
        $constants[$class][$constant] = "const $constant = '$constant';";
    }

    spl_autoload_register(static function (string $class) use ($constants): void {
        $namespace = (string) strstr($class, strrchr($class, '\\') ?: '\\', true);
        $name = ltrim(strrchr($class, '\\') ?: $class, '\\');
        eval('namespace '.$namespace.' { class '.$name.' {'.implode('', $constants[$name] ?? []).'
            public function __construct() {}
            public function __call($n, $a) { return $this; }
            public static function __callStatic($n, $a) { return new static(); }
            public function __get($n) { return $this; }
            public function __toString() { return ""; }
        } }');
    });

    foreach (['TL_MODE' => 'BE', 'TL_ROOT' => '', 'TL_PATH' => '', 'VERSION' => '4.13', 'BUILD' => '0', 'REQUEST_TOKEN' => ''] as $name => $value) {
        define($name, $value);
    }

    function array_insert(&$array, $position, $insert): void
    {
        $array = array_merge(array_slice((array) $array, 0, $position), (array) $insert, array_slice((array) $array, $position));
    }

    error_reporting(0);
    ob_start();
    (static function () use ($file): void { require $file; })();
    ob_end_clean();

    // Everything but the keys and the column definitions is irrelevant, and may not fit into JSON
    $keys = static fn ($array): array => array_map(static fn () => 1, (array) $array);
    $result = array_map(static fn ($list) => array_map($keys, (array) $list), array_intersect_key($GLOBALS, ARRAYS));

    foreach ($GLOBALS['TL_DCA'] ?? [] as $table => $dca) {
        $result['TL_DCA'][$table] = [
            'palette' => $keys($dca['palettes'] ?? []),
            'subpalette' => $keys($dca['subpalettes'] ?? []),
            'field' => array_map(static fn ($field) => $field['sql'] ?? null, $dca['fields'] ?? []),
        ];
    }

    echo 'surface:', json_encode($result, JSON_THROW_ON_ERROR);
    exit;
}

function configuration(string $file, string $path): array
{
    $output = (string) shell_exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, __FILE__, '--run', $file])).' 2>/dev/null');

    // A file that ends with a fatal error or exit
    if (!str_starts_with($output, 'surface:')) {
        fwrite(STDERR, "could not run $path, list its entries by hand\n");

        return ["not readable: $path"];
    }

    $lines = [];
    $result = json_decode(substr($output, 8), true, flags: JSON_THROW_ON_ERROR);

    foreach ($result['TL_DCA'] ?? [] as $table => $parts) {
        foreach (['palette', 'subpalette'] as $kind) {
            foreach (array_diff_key($parts[$kind], ['__selector__' => 1]) as $name => $_) {
                $lines[] = "dca $kind $table.$name";
            }
        }

        foreach ($parts['field'] as $name => $sql) {
            $lines[] = "dca field $table.$name";

            if (null !== $sql) {
                $lines[] = "dca column $table.$name ".(is_array($sql) ? json_encode($sql) : $sql);
            }
        }
    }

    foreach (array_intersect_key(ARRAYS, $result) as $key => $kind) {
        // These three have categories, the others only names
        $names = in_array($key, ['TL_CTE', 'FE_MOD', 'BE_MOD'], true) ? array_merge(...array_values($result[$key])) : $result[$key];

        foreach ($names as $name => $_) {
            $lines[] = "$kind $name";
        }
    }

    return $lines;
}

function classes(string $code): array
{
    $lines = [];
    $namespace = '';
    $doc = '';
    $t = tokens($code, true);

    for ($i = 0; isset($t[$i]); ++$i) {
        if ($t[$i]->is(T_NAMESPACE) && $t[$i + 1]->is([T_NAME_QUALIFIED, T_STRING])) {
            $namespace = $t[$i + 1]->text.'\\';
        } elseif ($t[$i]->is(T_DOC_COMMENT)) {
            $doc = $t[$i]->text;
        } elseif ($t[$i]->is([';', '}'])) {
            $doc = '';
        }

        // Not Foo::class and not an anonymous class
        if (!$t[$i]->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM]) || !$t[$i + 1]->is(T_STRING) || ($i && $t[$i - 1]->is(T_DOUBLE_COLON))) {
            continue;
        }

        $class = $namespace.$t[$i + 1]->text;
        $public = !str_contains($doc, '@internal');
        $final = false;

        for ($j = $i - 1; $j >= 0 && $t[$j]->is([T_FINAL, T_ABSTRACT, T_READONLY]); --$j) {
            $final = $final || $t[$j]->is(T_FINAL);
        }

        while (!$t[$i]->is('{')) {
            ++$i;
        }

        if ($public) {
            $lines[] = "class $class";
        }

        for ($member = [], $memberDoc = '', $parens = 0, ++$i; isset($t[$i]) && !($t[$i]->is('}') && !$member); ++$i) {
            if ($t[$i]->is(T_DOC_COMMENT)) {
                $memberDoc = $t[$i]->text;
                continue;
            }

            if ($t[$i]->is(T_ATTRIBUTE) && !$parens) {
                for ($depth = 1; $depth; $depth += $t[$i]->is(['[', T_ATTRIBUTE]) ? 1 : ($t[$i]->is(']') ? -1 : 0)) {
                    ++$i;
                }

                continue;
            }

            $parens += $t[$i]->is(['(', '[']) ? 1 : ($t[$i]->is([')', ']']) ? -1 : 0);

            if ($parens || !$t[$i]->is([';', '{'])) {
                $member[] = $t[$i];
                continue;
            }

            if ($t[$i]->is('{')) {
                for ($depth = 1; $depth; $depth += $t[$i]->is(['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) ? 1 : ($t[$i]->is('}') ? -1 : 0)) {
                    ++$i;
                }
            }

            $has = static fn (int $id): bool => (bool) array_filter($member, static fn ($m) => $m->is($id));
            $kind = $has(T_FUNCTION) ? 'method' : ($has(T_CONST) ? 'constant' : ($has(T_CASE) ? 'case' : ($has(T_VARIABLE) ? 'property' : null)));
            $modifiers = array_slice($member, 0, 4);
            $hidden = array_filter($modifiers, static fn ($m) => $m->is(T_PRIVATE) || $final && $m->is(T_PROTECTED));

            if ($public && $kind && !$hidden && !str_contains($memberDoc, '@internal')) {
                $lines[] = "$kind $class ".text($member);
            }

            $member = [];
            $memberDoc = '';
        }

        $doc = '';
    }

    return $lines;
}

function attributes(string $code): array
{
    $lines = [];

    // foreach ($GLOBALS['TL_HOOKS']['name'] …: the bundle offers this hook itself
    preg_match_all('/foreach\s*\(\s*\$GLOBALS\[.TL_HOOKS.\]\[[\'"](\w+)/', $code, $hooks);

    foreach ($hooks[1] as $hook) {
        $lines[] = "hook offered $hook";
    }

    preg_match('/\bclass\s+(\w+)/', $code, $class);
    $derived = strtolower(preg_replace(['/([A-Z]+)([A-Z][a-z])/', '/([a-z\d])([A-Z])/'], '\1_\2', preg_replace('/Controller$/', '', $class[1] ?? '')));

    $names = implode('|', array_keys(ATTRIBUTES));
    preg_match_all('/(?:(?:#\[|,)\s*[\w\\\\]*\bAs|\*\s*@)('.$names.')\b\s*(?:\(\s*(?:(?:type|name)\s*[:=]\s*)?(?:([\'"])(.*?)\2|(?:self|static)::(\w+))?)?/', $code, $all, PREG_SET_ORDER);

    foreach ($all as $m) {
        $name = $m[3] ?? '';

        if ('' !== ($m[4] ?? '') && preg_match('/const\s+(?:string\s+)?'.$m[4].'\s*=\s*[\'"](.+?)[\'"]/', $code, $const)) {
            $name = $const[1];
        }

        $lines[] = ATTRIBUTES[$m[1]].' '.('' !== $name ? $name : $derived);
    }

    // Settings in configure() or a Configuration class
    preg_match_all('/->(?:array|boolean|enum|float|integer|scalar|string|variable)Node\(\s*[\'"](\w+)/', $code, $settings);
    // $template->set('name', …), $template->name = …, and the same with $this->Template
    preg_match_all('/\$(?:this->)?template->(?:set\(\s*[\'"](\w+)|(\w+)\s*=(?![=>]))/i', $code, $variables);

    foreach ($settings[1] as $setting) {
        $lines[] = "setting $setting";
    }

    foreach (array_filter([...$variables[1], ...$variables[2]]) as $variable) {
        $lines[] = "template variable $variable";
    }

    preg_match_all('/#\[Route\((?:[^\]]*?)\bname:\s*[\'"](.+?)[\'"]/', $code, $routes);

    foreach ($routes[1] as $route) {
        $lines[] = "route $route";
    }

    if (str_contains($code, 'replaceInsertTags') && preg_match('/TL_HOOKS\W+replaceInsertTags|Hook\(\s*(?:hook:\s*)?[\'"]replaceInsertTags/', $code)) {
        $lines[] = 'insert tags of the replaceInsertTags hook: list them by hand';
    }

    return $lines;
}

function services(string $file, string $code): array
{
    $lines = [];

    if (str_ends_with($file, '.xml')) {
        preg_match_all('/<(service|route)\s[^>]*\bid="([^"]+)"/', $code, $all, PREG_SET_ORDER);

        return array_map(static fn ($m) => "$m[1] $m[2]", $all);
    }

    if (preg_match('/^services:\s*\n(.*?)(?=^\S|\z)/ms', $code, $block)) {
        preg_match('/^( +)[^\s#]/m', $block[1], $indent);
        preg_match_all('/^'.($indent[1] ?? '    ').'([\'"]?)([^\s#_\'"][^\'"\n]*?)\1:(?:\s|$)/m', $block[1], $ids);

        foreach ($ids[2] as $id) {
            // Foo\: loads a directory, its services are named after the classes
            $lines[] = str_ends_with($id, '\\') ? "services loaded from $id" : "service $id";
        }
    } elseif (str_contains(basename($file), 'rout')) {
        // Entries with "resource" load other routes and are none themselves
        preg_match_all('/^([\w.]+):\s*\n(?!(?:[ \t]+.*\n)*?[ \t]+resource:)/m', $code, $routes);
        $lines = array_map(static fn ($id) => "route $id", $routes[1]);
    }

    preg_match_all('/contao\.(content_element|frontend_module)\b[^\n]*?\btype:\s*[\'"]?(\w+)/', $code, $tags, PREG_SET_ORDER);

    foreach ($tags as $m) {
        $lines[] = ('content_element' === $m[1] ? 'content element ' : 'front end module ').$m[2];
    }

    return $lines;
}

function surface(string $bundle): array
{
    if (!is_file("$bundle/composer.json")) {
        fwrite(STDERR, "no composer.json in $bundle\n");
        exit(2);
    }

    $lines = [];
    $composer = json_decode(file_get_contents("$bundle/composer.json"), true, flags: JSON_THROW_ON_ERROR);

    foreach ($composer['require'] ?? [] as $package => $version) {
        $lines[] = "requires $package $version";
    }

    $directory = new RecursiveDirectoryIterator($bundle, FilesystemIterator::SKIP_DOTS);
    $filter = new RecursiveCallbackFilterIterator($directory, static fn ($f) => !in_array($f->getFilename(), ['vendor', 'node_modules', 'tests', 'var', '.git'], true));

    foreach (new RecursiveIteratorIterator($filter) as $file) {
        $path = str_replace('\\', '/', substr($file->getPathname(), strlen($bundle) + 1));

        if (preg_match('~^(?:.*/)?(?:contao|Resources/contao)/templates/(.+?)\.(html5|\w+\.twig)$~', $path, $m)) {
            $root = dirname($file->getPathname());

            // Subdirectories only count below a .twig-root
            while (!is_file("$root/.twig-root") && 'templates' !== basename($root)) {
                $root = dirname($root);
            }

            $name = is_file("$root/.twig-root") ? substr($file->getPathname(), strlen($root) + 1, -strlen($m[2]) - 1) : basename($m[1]);
            $lines[] = 'template '.$name;
        } elseif (preg_match('~(?:^|/)templates/(.+\.twig)$~', $path, $m)) {
            $lines[] = 'template (bundle) '.$m[1];
        } elseif (str_ends_with($path, '.php') && !preg_match('~(^|/)(languages|ecs\.php|rector\.php|\.[^/]+)(/|$)~', $path)) {
            $code = file_get_contents($file->getPathname());
            array_push($lines, ...classes($code), ...attributes($code));

            if (preg_match('~^(?:.*/)?contao/(?:dca/\w+|config/config)\.php$~', $path)) {
                array_push($lines, ...configuration($file->getPathname(), $path));
            }
        } elseif (preg_match('~(^|/)config/.*\.(ya?ml|xml)$~', $path)) {
            array_push($lines, ...services($path, file_get_contents($file->getPathname())));
        }
    }

    $lines = array_values(array_unique($lines));
    sort($lines);

    return $lines;
}

if (3 === $argc && '--run' === $argv[1]) {
    run($argv[2]);
}

if ($argc < 2 || $argc > 3) {
    fwrite(STDERR, "Usage: php surface.php <bundle> | php surface.php <old> <new>\n");
    exit(2);
}

$old = surface(rtrim($argv[1], '/'));

if (2 === $argc) {
    echo implode("\n", $old), "\n";
    exit;
}

$new = surface(rtrim($argv[2], '/'));
$gone = array_diff($old, $new);
$changes = [...array_map(static fn ($l) => "$l\0-", $gone), ...array_map(static fn ($l) => "$l\0+", array_diff($new, $old))];
sort($changes);

foreach ($changes as $change) {
    [$line, $sign] = explode("\0", $change);
    echo "$sign $line\n";
}

echo count($gone), ' gone, ', count($changes) - count($gone), ' new, ', count(array_intersect($old, $new)), " unchanged\n";
exit($gone ? 1 : 0);
