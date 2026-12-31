<?php

/*
 * Searches a Contao bundle for problems, and turns the reviewed findings into a report.
 *
 * Usage: php review.php <bundle> [--contao=5.7,6.0] > findings.json
 *        php review.php --markdown findings.json > report.md
 *
 * It only reads files, nothing of the bundle is executed. Without --contao it takes the versions from composer.json.
 * "status": "check" marks a candidate: read the code, then set it to "confirmed" or delete the finding.
 * It does not follow values through the code, and does not find SQL in lower case.
 */

declare(strict_types=1);

const SEVERITIES = ['critical', 'high', 'medium', 'low'];
const INPUT = '(?:Input::(?:get|post|cookie|findPost|postRaw|postHtml|postUnsafeRaw)\b|\$_(?:GET|POST|REQUEST|COOKIE|SERVER)\b|\$request->|getCurrentRequest\(\))';
const SQL = '/\b(?:SELECT\s.+\sFROM|SELECT\s+(?:DISTINCT\s+)?[\'\"]$|UPDATE\s+\S+\s+SET|DELETE\s+FROM|INSERT\s+INTO|WHERE|ORDER BY|LIMIT)\b/s';

// Gone since the version: [version, pattern, replacement]. Each entry was checked in the core of 4.13, 5.7 and 6.0.
const GONE = [
    ['5.7', '~\b(?:TL_MODE|TL_ROOT|TL_SCRIPT|REQUEST_TOKEN|BE_USER_LOGGED_IN|FE_USER_LOGGED_IN)\b(?!\s*\()~', 'the services `contao.routing.scope_matcher`, `contao.csrf.token_manager`, `contao.security.token_checker`, the parameter `kernel.project_dir`'],
    ['5.7', '~(?<![\w>:\\\\$])\\\\?(?:deserialize|specialchars|standardize|trimsplit|array_insert|log_message)\s*\(~', '`Contao\StringUtil`, `Contao\ArrayUtil` or a logger'],
    ['5.7', '~\bSystem::log\s*\(|\$this->log\s*\(~', 'the service `monolog.logger.contao.general` or `monolog.logger.contao.error`'],
    ['5.7', '~(?:\bController::|\$this->)(?:replaceInsertTags|generateFrontendUrl|addImageToTemplate|parseSimpleTokens|getPageDetails)\s*\(|\bStringUtil::parseSimpleTokens\s*\(~', '`contao.insert_tag.parser`, `contao.routing.content_url_generator`, `contao.image.studio`, `contao.string.simple_token_parser` or `PageModel::findWithDetails()`'],
    ['5.7', '~\b(?:FormTextField|FormTextArea|FormSelectMenu|FormCheckBox|FormRadioButton|FormFileUpload|ContentMedia|ModulePassword)\b~', 'the new class name, e.g. `FormText`, `FormTextarea`, `FormSelect`, `ContentPlayer`, `ModuleLostPassword`'],
    ['5.7', '~\bContainerAwareInterface\b~', 'constructor injection'],
    ['5.7', '~\b(?:Input|Environment)::getInstance\s*\(~', 'the static methods'],
    ['6.0', '~\bServiceAnnotation\\\\|@(?:Hook|Callback|CronJob|FrontendModule)\(~', 'the `As…` attributes'],
    ['6.0', '~\bfunction\s+getResponse\s*\(\s*\\\\?(?:Contao\\\\)?Template\s~', '`Contao\CoreBundle\Twig\FragmentTemplate $template`'],
    ['6.0', '~[\'"]child_record_callback[\'"]~', '`label_callback`'],
    ['6.0', '~\b(?:High|Normal|Low)PriorityMessageInterface\b~', '`#[AsMessage(\'contao_prio_…\')]`'],
    ['6.0', '~\bEntityCacheTags\b~', '`CacheTagManager`'],
    ['6.0', '~\bFilterPageTypeEvent\b~', 'permissions in the DCA'],
    ['6.0', '~->executeUpdate\s*\(|\bPARAM_(?:INT|STR)_ARRAY\b|->getSchemaManager\s*\(~', '`executeStatement()`, `ArrayParameterType`, `createSchemaManager()`; they work in DBAL 3 and 4'],
];
const DATABASE = '~\bDatabase::getInstance|->Database\b|\buse\s+Doctrine\\\\DBAL\\\\Connection\b|->(?:createQueryBuilder|executeQuery|executeStatement)\s*\(|\b\w*Model::(?:find|count)|\bnew\s+\w+Model\b~';

/** @return never */
function fail(string $message): void
{
    fwrite(STDERR, "$message\n");
    exit(2);
}

/** Replaces the text with blanks, but keeps the length and the lines, so that offsets stay right. */
function blank(string $text): string
{
    return preg_replace('/[^\n]/', ' ', $text);
}

final class Review
{
    /** @var array<string, array<string, mixed>> */
    public array $findings = [];

    private string $file = '';

    private string $source = '';

    /** @param list<string> $versions */
    public function __construct(private readonly string $bundle, private readonly array $versions)
    {
    }

    public function run(): void
    {
        $directories = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($this->bundle, FilesystemIterator::SKIP_DOTS),
            static fn (SplFileInfo $f) => !$f->isLink() && !($f->isDir() && in_array($f->getFilename(), ['vendor', 'node_modules', 'var', 'tests', 'Tests', '.git'], true)),
        );
        $files = [];

        foreach (new RecursiveIteratorIterator($directories) as $file) {
            $files[substr($file->getPathname(), strlen($this->bundle) + 1)] = strtolower($file->getExtension());
        }

        ksort($files);

        foreach ($files as $file => $extension) {
            if ((int) filesize("$this->bundle/$file") > 1_000_000) {
                continue;
            }

            $this->file = $file;
            $this->source = file_get_contents("$this->bundle/$file");

            match ($extension) {
                'php' => $this->php(),
                'twig', 'html5' => $this->template($extension, $files),
                'yaml', 'yml' => $this->yaml(),
                'css', 'scss' => $this->css(),
                default => null,
            };
        }

        $this->package($files);
    }

    private function add(string $rule, string $severity, string $kind, string $status, int|string $at, string $title, string $fix): void
    {
        // An offset in the current file, or a text to look for in it
        $offset = is_int($at) ? $at : (int) strpos($this->source, $at);
        $line = substr_count($this->source, "\n", 0, min($offset, strlen($this->source))) + 1;
        $location = ['file' => $this->file, 'line' => $line];
        // Holes stay separate, each needs its own look. Everything else is one finding with several places.
        $key = "$rule|$title".(str_starts_with($rule, 'SEC') ? "|$this->file|$line" : '');
        $this->findings[$key] ??= compact('rule', 'severity', 'kind', 'status', 'title', 'fix') + ['locations' => []];

        if (!in_array($location, $this->findings[$key]['locations'], true)) {
            $this->findings[$key]['locations'][] = $location;
        }
    }

    /** @return list<array{string, int}> */
    private function all(string $pattern, string $text): array
    {
        preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE);

        return $matches[0];
    }

    /**
     * Matches in the code, but not those within a string. A pattern that looks for a string begins with its quote.
     *
     * @return list<array{string, int}>
     */
    private function code(string $pattern, string $code, string $bare): array
    {
        return array_values(array_filter($this->all($pattern, $code), static fn ($m) => ' ' !== $bare[$m[1]] || str_contains('\'"', $m[0][0])));
    }

    private function php(): void
    {
        $tokens = PhpToken::tokenize($this->source);
        // $code is the file without comments, $bare also without the content of strings
        $code = $bare = '';

        foreach ($tokens as $token) {
            $comment = $token->is([T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML]);
            $code .= $comment ? blank($token->text) : $token->text;
            $bare .= $comment || $token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]) ? blank($token->text) : $token->text;
        }

        $this->sql($tokens);
        $this->loops($bare);

        foreach ($this->code('~(?<![\w>:$])(?<!function )unserialize\s*\((?![^;]*allowed_classes\D+false)~', $code, $bare) as [, $at]) {
            $this->add('SEC-004', 'high', 'error', 'check', $at, '`unserialize()` creates objects from the data', '`StringUtil::deserialize()`, or `[\'allowed_classes\' => false]` as the second argument');
        }

        foreach ($this->all('~(?<![\w>:$])(?<!function )(?:eval|exec|shell_exec|system|passthru|proc_open|popen)\s*\(|\bfromShellCommandline\s*\([^)]*\$|\bcreate_function\s*\(~', $bare) as [$match, $at]) {
            $this->add('SEC-010', 'high', 'error', 'check', $at, '`'.trim(strtok($match, '(')).'()` runs a command or code', '`new Process([\'command\', $argument])` with a list of arguments');
        }

        foreach ($this->all('~\b(?:echo|print)\b[^;]*'.INPUT.'~', $bare) as [, $at]) {
            $this->add('SEC-002', 'critical', 'error', 'check', $at, 'Input of the visitor is printed', 'Output it in a Twig template, which escapes it');
        }

        foreach ($this->all('~(?:->|::)(?:replace|replaceInline|replaceInsertTags)\s*\([^;]*'.INPUT.'~', $bare) as [, $at]) {
            $this->add('SEC-003', 'critical', 'error', 'check', $at, 'Insert tags are replaced in input of the visitor', 'Only replace them in texts of editors');
        }

        foreach ($this->all('~[\'"]_token_check[\'"]\s*=>\s*false~', $code) as [, $at]) {
            $this->add('SEC-005', 'high', 'error', 'check', $at, 'The route turns off the check of the request token', 'Leave the check on, or let the route authenticate itself, e.g. with a signature');
        }

        foreach ($this->all('~#\[(?:\w+\\\\)*Route\((?:[^()\'"]|\'[^\']*\'|"[^"]*"|\((?:[^()]|\([^()]*\))*\))*\)~', $code) as [$route, $at]) {
            if (preg_match('/[\'"](?:POST|PUT|PATCH|DELETE)[\'"]/', $route) && !preg_match('/_token_check|_scope/', $code)) {
                $this->add('SEC-005', 'medium', 'error', 'check', $at, 'The route changes something, but nothing makes Contao check the request token', '`defaults: [\'_token_check\' => true]`, or `_scope`, unless the route authenticates itself');
            }
        }

        $this->secrets($code);
        $this->gone($code, $bare);
        $this->structure($tokens, $code, $bare);
    }

    /** @param list<PhpToken> $tokens */
    private function sql(array $tokens): void
    {
        $statement = [];

        foreach ($tokens as $i => $token) {
            if ($token->is([T_COMMENT, T_DOC_COMMENT, T_WHITESPACE, T_INLINE_HTML])) {
                continue;
            }

            // A statement ends here, and so does a function or an entry of an array
            if ($token->is([';', '{', '}']) && !($tokens[$i - 1] ?? null)?->is([T_ENCAPSED_AND_WHITESPACE])) {
                $this->query($statement);
                $statement = [];

                continue;
            }

            $statement[] = $token;
        }

        $this->query($statement);
    }

    /** @param list<PhpToken> $statement */
    private function query(array $statement): void
    {
        $quoted = false;
        $before = '';

        foreach ($statement as $i => $token) {
            if ($token->is(['"', T_START_HEREDOC, T_END_HEREDOC])) {
                $quoted = !$quoted && !$token->is(T_END_HEREDOC);
                $before = $quoted ? '' : $before;

                continue;
            }

            if ($token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])) {
                $before .= $token->text;
            }

            // The variable is in the string, or is appended to it
            $previous = $statement[$i - 1] ?? null;
            $part = '';

            if ($quoted && $token->is(T_VARIABLE)) {
                $part = $token->text;
            } elseif (!$quoted && $token->is('.') && $previous?->is([T_CONSTANT_ENCAPSED_STRING, '"', T_END_HEREDOC])) {
                for ($j = $i + 1, $depth = 0; isset($statement[$j]); ++$j) {
                    $depth += $statement[$j]->is(['(', '[']) ? 1 : ($statement[$j]->is([')', ']']) ? -1 : 0);

                    if ($depth < 0 || (!$depth && $statement[$j]->is(['.', ',', '?', ':']))) {
                        break;
                    }

                    $part .= $statement[$j]->text;
                }
            }

            // Numbers, placeholders and quoted names are safe
            if (!preg_match('/\$|'.INPUT.'/', $part) || !preg_match(SQL, $before) || preg_match('/^\(int\)|^(?:intval|count)\(|array_fill|str_repeat|intval|quoteIdentifier|quoteSingleIdentifier|getInExpression|^\$\w*placeholders\b/i', $part)) {
                continue;
            }

            $input = (bool) preg_match('/'.INPUT.'/', $part);
            $this->add('SEC-001', $input ? 'critical' : 'high', 'error', $input ? 'confirmed' : 'check', $token->pos, $input ? 'Input of the visitor is part of an SQL statement' : 'A variable is part of an SQL statement', 'Pass the value as a parameter: `WHERE id = ?`, for lists `ArrayParameterType`');

            return;
        }
    }

    private function loops(string $bare): void
    {
        if (preg_match('~(?:^|/)(?:Migration|Command)/~', $this->file)) {
            return;
        }

        foreach ($this->all('~\b(?:foreach|for|while)\s*\(~', $bare) as [$match, $at]) {
            $condition = $this->balanced($bare, $at + strlen($match) - 1);
            $start = $condition + strspn($bare, " \n\t", $condition);

            if ('{' !== ($bare[$start] ?? '')) {
                continue;
            }

            $body = substr($bare, $start, $this->balanced($bare, $start) - $start);

            foreach ($this->all('~->(?:executeQuery|prepare|getRelated)\s*\(|\$(?:this->)?\w*(?:connection|db)->fetch\w+\s*\(|\$(?:this->)?\w*repository->(?:find|get|count|load)\w*\s*\(|\w+Model::(?:find|count)\w*\s*\(~i', $body) as [, $offset]) {
                $this->add('PERF-001', 'medium', 'recommendation', 'check', $start + $offset, 'A query runs in a loop', 'Load all records with one query before the loop, e.g. with `WHERE id IN (?)`');
            }
        }
    }

    /** The offset after the bracket that closes the one at $at. */
    private function balanced(string $text, int $at): int
    {
        [$open, $close] = '{' === $text[$at] ? ['{', '}'] : ['(', ')'];

        for ($depth = 0, $length = strlen($text); $at < $length; ++$at) {
            $depth += $text[$at] === $open ? 1 : ($text[$at] === $close ? -1 : 0);

            if (!$depth) {
                return $at + 1;
            }
        }

        return $length;
    }

    private function secrets(string $code): void
    {
        // The value itself never gets into the report
        foreach ($this->all('~(?:password|passwd|secret|token|api_?key|private_?key)\w*[\'"]?\s*(?:=>|=|:)\s*[\'"]?(?=[\w+/=-]*\d)(?=[\w+/=-]*[A-Za-z])[\w+/=-]{20,}~i', $code) as [, $at]) {
            $this->add('SEC-008', 'high', 'error', 'check', $at, 'This looks like a password or key', 'Read it from the configuration with `%env(…)%`. If it is real, replace it: it stays in the Git history');
        }
    }

    private function gone(string $code, string $bare): void
    {
        foreach (GONE as [$version, $pattern, $replacement]) {
            // Annotations are in comments
            foreach (str_contains($pattern, 'ServiceAnnotation') ? $this->all($pattern, $this->source) : $this->code($pattern, $code, $bare) as [$match, $at]) {
                // A method or function of the bundle with the same name
                if (preg_match('/(\w+)\s*\($/', $match, $name) && preg_match("/\bfunction\s+$name[1]\s*\(/", $code)) {
                    continue;
                }

                $this->removed($version, $at, '`'.trim($match, " \t\n(\\'\"").'` does not exist', "Use $replacement");
            }
        }
    }

    private function removed(string $version, int $at, string $title, string $fix): void
    {
        $supported = [] !== array_filter($this->versions, static fn ($v) => version_compare($v, $version, '>='));
        $title .= " from Contao $version on";
        $supported
            ? $this->add('COMP-010', 'high', 'error', 'check', $at, $title, $fix)
            : $this->add('COMP-010', 'low', 'recommendation', 'check', $at, "$title, which the bundle does not support yet", $fix);
    }

    /** @param list<PhpToken> $tokens */
    private function structure(array $tokens, string $code, string $bare): void
    {
        $inSrc = str_starts_with($this->file, 'src/') && !str_starts_with($this->file, 'src/Resources/');

        if (!preg_match('~(?:^|/)(?:Repository|Migration)/~', $this->file)) {
            foreach ($this->all(DATABASE, $bare) as [, $at]) {
                $this->add('ARCH-002', 'medium', 'recommendation', 'check', $at, 'Database access outside a repository', 'Move the query to a class in `src/Repository` that returns a DTO');
            }
        }

        if ($inSrc) {
            foreach ($this->all('~getContainer\(\)\s*->\s*get\s*\(|\$this->container->get\s*\(~', $bare) as [, $at]) {
                $this->add('SF-001', 'medium', 'recommendation', 'check', $at, 'A service is taken from the container', 'Pass it to the constructor');
            }

            if (!preg_match('/declare\s*\(\s*strict_types\s*=\s*1/', $code)) {
                $this->add('PHP-001', 'low', 'recommendation', 'confirmed', 0, 'No `declare(strict_types=1)`', 'Add it, and test the class: values of the wrong type then throw an error');
            }

            if (count($classes = $this->all('~^(?:(?:final|abstract|readonly)\s+)*(?:class|interface|trait|enum)\s+\w+~m', $bare)) > 1) {
                $this->add('PHP-002', 'medium', 'recommendation', 'confirmed', $classes[1][1], 'More than one class in a file', 'One file per class, the autoloader does not find the others');
            }
        }

        foreach ($this->all('~\bextends\s+\\\\?(?:Contao\\\\)?(?:Module|ContentElement|Hybrid)\b~', $bare) as [, $at]) {
            $this->add('CTO-004', 'medium', 'recommendation', 'confirmed', $at, 'The element or module is based on the old class', 'A fragment controller with a Twig template, and the same type');
        }

        foreach ($this->all('~str_replace\s*\([^;]*[\'"]palettes[\'"]|[\'"]palettes[\'"]\]\s*\[[^\]]+\]\s*\.=~', $code) as [, $at]) {
            $this->add('CTO-003', 'medium', 'error', 'check', $at, 'A palette is changed as a string', '`PaletteManipulator`, otherwise the change is lost or in the wrong place if another extension changes the palette too');
        }

        foreach ($this->code('~\$_(?:GET|POST|COOKIE|SESSION|REQUEST)\b|\$objPage\b|\$GLOBALS\s*\[\s*[\'"](?:objPage|TL_LANGUAGE)[\'"]|->activeRecord\b|(?<![\w>:$])(?:exit|die)\b\s*[(;]~', $code, $bare) as [$match, $at]) {
            $this->add('CTO-012', 'low', 'recommendation', 'check', $at, '`'.preg_replace('/\W+$/', '', $match).(str_contains($match, '[') ? "']" : '').'` is an old way that works around Symfony', 'See the table "Coding style" in no-gos.md');
        }

        foreach ($this->all('~(?<![\w>:$])(?<!function )(?:var_dump|dump|dd|debug_print_backtrace)\s*\(~', $bare) as [$match, $at]) {
            $this->add('PHP-008', 'medium', 'error', 'confirmed', $at, 'Debug output `'.trim($match, " (\n").'()`', 'Remove it');
        }

        foreach ($this->all('~\bcatch\s*\([^)]*\)\s*\{\s*\}~', $bare) as [, $at]) {
            $this->add('PHP-006', 'medium', 'recommendation', 'check', $at, 'An exception disappears without a trace', 'Handle it, log it, or say in a comment why it does not matter');
        }

        foreach ($tokens as $token) {
            if ($token->is('@')) {
                $this->add('PHP-006', 'low', 'recommendation', 'check', $token->pos, 'An error is silenced with `@`', 'Check the condition before the call');
            }
        }

        foreach ($this->all('~(?<![\w>:$])file_get_contents\s*\(\s*[\'"]https?:~', $code) as [, $at]) {
            $this->add('PERF-004', 'medium', 'recommendation', 'check', $at, 'A request to another server without a timeout', 'The HTTP client of Symfony with `timeout` and `max_duration`');
        }
    }

    /** @param array<string, string> $files */
    private function template(string $extension, array $files): void
    {
        $text = preg_replace_callback('/\{#.*?#\}|<!--.*?-->/s', static fn ($m) => blank($m[0]), $this->source);

        if ('html5' === $extension) {
            if (!isset($files[preg_replace('/\.html5$/', '.html.twig', $this->file)])) {
                $this->removed('6.0', 0, 'The template format `.html5` does not exist', 'Use a Twig template');
            }
        } else {
            foreach ($this->all('~\|\s*raw\b~', $text) as [, $at]) {
                if (!preg_match('/\|\s*(?:sanitize_html(?:\([^)]*\))?|insert_tag_raw|insert_tag_html|csp_\w+(?:\([^)]*\))?)\s*$/', substr($text, 0, $at)) || !str_contains(substr($text, max(0, $at - 150), 150), 'sanitize_html')) {
                    $this->add('SEC-002', 'high', 'error', 'check', $at, '`|raw` turns off the escaping', '`|sanitize_html(\'contao\')`, or no filter if the value is plain text');
                }
            }

            foreach ($this->all('~\{%-?\s*autoescape\s+false~', $text) as [, $at]) {
                $this->add('SEC-002', 'high', 'error', 'check', $at, '`autoescape false` turns off the escaping', 'Leave it on, and use `|sanitize_html(\'contao\')` for the values with HTML');
            }

            foreach ($this->all('~@Contao_Global\b~', $text) as [, $at]) {
                $this->removed('6.0', $at, 'The namespace `@Contao_Global` does not exist', 'Use `@Contao`');
            }
        }

        foreach ($this->all('~(?<=\s)on(?:click|change|submit|load|mouseover)\s*=\s*["\']~i', $text) as [, $at]) {
            $this->add('CTO-012', 'low', 'recommendation', 'confirmed', $at, 'JavaScript in an HTML attribute', 'A file or a Stimulus controller. A content security policy blocks the attribute');
        }

        $this->html($text);
    }

    private function html(string $text): void
    {
        // Twig and PHP inside a tag may contain ">". \x01 marks where they were.
        $text = preg_replace_callback('/\{\{.*?\}\}|\{%.*?%\}|<\?.*?\?>/s', static fn ($m) => preg_replace('/[^\n]/', "\x01", $m[0]), $text);
        // Attributes that come from a variable may contain what seems to be missing
        $dynamic = static fn (string $tag) => str_contains(preg_replace('/"[^"]*"|\'[^\']*\'/', '', $tag), "\x01");

        foreach ($this->all('~<img\b[^>]*>~i', $text) as [$tag, $at]) {
            if (!$dynamic($tag) && !preg_match('/\salt\b/i', $tag)) {
                $this->add('A11Y-001', 'medium', 'error', 'confirmed', $at, 'An image has no `alt` attribute', 'The `figure` component, or `alt=""` for decoration');
            }
        }

        foreach ($this->all('~<(?:input|select|textarea)\b[^>]*>~i', $text) as [$tag, $at]) {
            $before = substr($text, 0, $at);
            $inLabel = (int) strripos($before, '<label') > (int) strripos($before, '</label');

            if (!$dynamic($tag) && !$inLabel && !preg_match('/type=["\']?(?:hidden|submit|button|reset|image)|\s(?:id|aria-label|aria-labelledby|title)=/i', $tag)) {
                $this->add('A11Y-002', 'medium', 'error', 'check', $at, 'A form field has no label', '`<label for="…">` with the `id` of the field');
            }
        }

        foreach ($this->all('~<(?:div|span|li|td|tr|p|img)\b[^>]*(?:\sonclick=|data-action=["\'](?:[^"\']*\s)?click->)[^>]*>~i', $text) as [$tag, $at]) {
            if (!preg_match('/\stabindex=/i', $tag)) {
                $this->add('A11Y-003', 'medium', 'error', 'check', $at, 'Something that is not a button reacts to clicks', '`<button type="button">`');
            }
        }

        foreach ($this->all('~\stabindex=["\']?[1-9]~i', $text) as [, $at]) {
            $this->add('A11Y-003', 'low', 'recommendation', 'confirmed', $at, 'A positive `tabindex` changes the order of the whole page', '`tabindex="0"`, and the right order in the HTML');
        }
    }

    private function css(): void
    {
        foreach ($this->all('~\boutline\s*:\s*(?:none|0)\b~i', $this->source) as [, $at]) {
            $this->add('A11Y-005', 'low', 'recommendation', 'check', $at, 'The outline of the focus is removed', 'Leave it, or show the focus in another way with `:focus-visible`');
        }
    }

    private function yaml(): void
    {
        $text = preg_replace_callback('/(?<=^|\s)#.*/m', static fn ($m) => blank($m[0]), $this->source);

        foreach ($this->all('~_token_check:\s*false~', $text) as [, $at]) {
            $this->add('SEC-005', 'high', 'error', 'check', $at, 'The route turns off the check of the request token', 'Leave the check on, or let the route authenticate itself, e.g. with a signature');
        }

        foreach ($this->all('~^\s+autowire:\s*true~m', $text) as [$match, $at]) {
            $this->add('SF-002', 'low', 'recommendation', 'confirmed', $at + strlen($match) - 1, 'The services use autowiring', 'Name the arguments, as Symfony recommends for bundles that others install');
        }

        foreach ($this->all('~^\s+public:\s*true~m', $text) as [$match, $at]) {
            $this->add('SF-004', 'low', 'recommendation', 'check', $at + strlen($match) - 1, 'Services are public', 'Private, unless Contao or a legacy class takes them from the container');
        }

        $this->secrets($text);
    }

    /** @param array<string, string> $files */
    private function package(array $files): void
    {
        $this->file = 'composer.json';
        $this->source = (string) @file_get_contents("$this->bundle/composer.json");
        $data = json_decode($this->source, true) ?? [];
        $require = $data['require'] ?? [];
        $names = array_map(strtolower(...), array_keys($files));

        if ('contao-bundle' !== ($data['type'] ?? '')) {
            $this->add('CTO-008', 'high', 'error', 'confirmed', '"type"', 'The package type is not `contao-bundle`', '`"type": "contao-bundle"`, otherwise the Contao Manager does not find it');
        }

        if (isset($require['contao/manager-bundle'])) {
            $this->add('CTO-008', 'medium', 'error', 'confirmed', '"contao/manager-bundle"', 'The bundle requires `contao/manager-bundle`', 'Require `contao/core-bundle`, so that it also works without the Managed Edition');
        } elseif (!isset($require['contao/core-bundle'])) {
            $this->add('CTO-008', 'high', 'error', 'confirmed', '"require"', 'The bundle does not require `contao/core-bundle`', 'Require it with the versions that were tested');
        }

        foreach ($require as $package => $constraint) {
            if (preg_match('~^(?:phpunit/|phpstan/|rector/|friendsofphp/php-cs-fixer|contao/(?:easy-coding-standard|rector|test-case)|symfony/phpunit-bridge)~', $package)) {
                $this->add('COMP-006', 'medium', 'error', 'confirmed', "\"$package\"", 'A development tool is in `require`', 'Move it to `require-dev`, otherwise every website installs it');
            }

            if ('*' === $constraint || preg_match('/^>=?[^<|]*$/', $constraint) && !str_starts_with($package, 'ext-')) {
                $this->add('COMP-006', 'medium', 'recommendation', 'confirmed', "\"$package\"", 'A version constraint has no upper limit', 'Only allow versions that were tested, e.g. `^5.7 || ^6.0`');
            }
        }

        if (!isset($require['php'])) {
            $this->add('COMP-006', 'low', 'recommendation', 'confirmed', '"require"', 'The PHP version is missing in `require`', 'The lowest version that was tested');
        }

        if (!isset($data['description'], $data['license']) || !preg_grep('/^(?:licen[sc]e|copying)(?:\.\w+)?$/', $names)) {
            $this->add('DOC-005', 'low', 'recommendation', 'confirmed', 0, 'Description, licence or the `LICENSE` file is missing', 'Add them, nobody may use the bundle without a licence');
        }

        if (!preg_grep('/^readme(?:\.\w+)?$/', $names)) {
            $this->add('DOC-001', 'low', 'recommendation', 'confirmed', 0, 'There is no README', 'Purpose, requirements, installation and an example');
        }

        if (!is_dir("$this->bundle/tests") && !is_dir("$this->bundle/Tests")) {
            $this->add('TEST-005', 'low', 'recommendation', 'confirmed', 0, 'There are no tests', 'Begin with the calculations and queries that would hurt most if they were wrong');
        }
    }
}

/** @return list<string> */
function versions(string $bundle): array
{
    $data = json_decode((string) @file_get_contents("$bundle/composer.json"), true) ?? [];
    $constraint = $data['require']['contao/core-bundle'] ?? $data['require']['contao/manager-bundle'] ?? '';

    // An open constraint like >=5.3 allows all later versions
    return array_values(array_filter(['5.7', '6.0'], static fn ($version) => '' === $constraint
        || preg_match('/(?:^|[|\s^~=])\s*v?'.$version[0].'(?:[.*]|\b)/', preg_replace('/<=?\s*[\d.]+/', '', $constraint))
        || '*' === $constraint
        || preg_match('/>=?\s*(\d+)[^<|]*(?:\||$)/', $constraint, $m) && $m[1] <= $version[0]));
}

function sorted(array $findings): array
{
    usort($findings, static fn ($a, $b) => [$a['kind'], array_search($a['severity'], SEVERITIES, true), $a['rule'], $a['locations'][0]['file'], $a['locations'][0]['line']]
        <=> [$b['kind'], array_search($b['severity'], SEVERITIES, true), $b['rule'], $b['locations'][0]['file'], $b['locations'][0]['line']]);

    return $findings;
}

function markdown(array $data): string
{
    $out = ["# Review: {$data['bundle']}", 'Contao '.implode(' and ', $data['contao']).", {$data['date']}"];
    $sections = [
        'Errors' => static fn ($f) => 'confirmed' === $f['status'] && 'error' === $f['kind'],
        'Recommendations' => static fn ($f) => 'confirmed' === $f['status'] && 'recommendation' === $f['kind'],
        'Not checked yet' => static fn ($f) => 'confirmed' !== $f['status'],
    ];
    $intro = [
        'Errors' => 'Security holes, and what does not work in a supported version or for some of the users.',
        'Recommendations' => 'It works, but is hard to maintain, slow or about to go.',
        'Not checked yet' => 'Found by a search. Whether it is a problem depends on the code around it.',
    ];
    $rows = '';

    foreach ($sections as $title => $filter) {
        $count = array_count_values(array_column(array_filter($data['findings'], $filter), 'severity'));
        $rows .= "\n| $title | ".implode(' | ', array_map(static fn ($s) => $count[$s] ?? 0, SEVERITIES)).' |';
    }

    $out[] = '| | '.implode(' | ', SEVERITIES)." |\n|---|---|---|---|---|$rows";
    $number = 0;

    foreach ($sections as $title => $filter) {
        if (!$findings = sorted(array_filter($data['findings'], $filter))) {
            continue;
        }

        array_push($out, "## $title", $intro[$title]);

        foreach ($findings as $f) {
            $places = array_map(static fn ($l) => "`{$l['file']}:{$l['line']}`", array_slice($f['locations'], 0, 10));
            $more = count($f['locations']) - count($places);
            $out[] = '### '.++$number.". {$f['title']}\n\n**{$f['severity']}**, {$f['rule']}, ".implode(', ', $places).($more ? " and $more more" : '')
                .(isset($f['reason']) ? "\n\n{$f['reason']}" : '')."\n\n**Instead:** {$f['fix']}";
        }
    }

    $out[] = '## Checks';
    $out[] = $data['checks']
        ? "| Check | Result | |\n|---|---|---|\n".implode("\n", array_map(static fn ($c) => "| {$c['name']} | {$c['result']} | ".($c['note'] ?? '').' |', $data['checks']))
        : 'Only the search of review.php ran.';

    return implode("\n\n", $out)."\n";
}

$options = array_values(preg_grep('/^--/', array_slice($argv, 1)));
$arguments = array_values(preg_grep('/^--/', array_slice($argv, 1), PREG_GREP_INVERT));

if (1 !== count($arguments) || count($options) > 1 || ($options && '--markdown' !== $options[0] && !preg_match('/^--contao=\d+\.\d+(?:,\d+\.\d+)*$/', $options[0]))) {
    fail("Usage: php review.php <bundle> [--contao=5.7,6.0]\n       php review.php --markdown findings.json");
}

if (['--markdown'] === $options) {
    $data = json_decode((string) @file_get_contents($arguments[0]), true) ?? fail("$arguments[0] is not valid JSON");

    foreach ($data['findings'] ?? fail('There is no list "findings"') as $i => $f) {
        if (array_diff(['rule', 'severity', 'kind', 'status', 'title', 'fix', 'locations'], array_keys($f)) || !$f['locations'] || !in_array($f['severity'], SEVERITIES, true)
            || !in_array($f['kind'], ['error', 'recommendation'], true) || !in_array($f['status'], ['confirmed', 'check'], true)) {
            fail('Finding '.($i + 1).' is incomplete, or has an unknown severity, kind or status');
        }
    }

    echo markdown($data);
    exit;
}

$bundle = realpath($arguments[0]) ?: fail("$arguments[0] does not exist");
is_file("$bundle/composer.json") || fail("$bundle has no composer.json");
$versions = $options ? explode(',', substr($options[0], 9)) : versions($bundle);
$review = new Review($bundle, $versions);
$review->run();

echo json_encode([
    'bundle' => json_decode(file_get_contents("$bundle/composer.json"), true)['name'] ?? basename($bundle),
    'contao' => $versions,
    'date' => date('Y-m-d'),
    'checks' => [],
    'findings' => sorted(array_values($review->findings)),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
