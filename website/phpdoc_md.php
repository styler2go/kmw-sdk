<?php

/**
 * Generates the Markdown API reference of the PHP SDK for the documentation site.
 *
 *     php website/phpdoc_md.php php/src website/docs/api/php
 *
 * Uses PHP's Reflection API and the docblocks of the public classes; no dependencies. Classes,
 * methods and constructors tagged `@internal`, private and protected members and the
 * `Kmw\Sdk\Internal` namespace are left out. Writes one page per class plus an index page and a
 * `.nav.yml` for mkdocs-awesome-nav.
 */

declare(strict_types=1);

const ROOT_NS = 'Kmw\\Sdk';
const PHPDOC_SHAPE_TAG = 'phpstan-type';

if ($argc !== 3) {
    fwrite(STDERR, "usage: php phpdoc_md.php <src-dir> <out-dir>\n");
    exit(2);
}
$srcDir = rtrim(realpath($argv[1]) ?: exit("missing source dir {$argv[1]}\n"), '/');
$outDir = rtrim($argv[2], '/');

spl_autoload_register(static function (string $class) use ($srcDir): void {
    if (str_starts_with($class, ROOT_NS . '\\')) {
        $file = $srcDir . '/' . str_replace('\\', '/', substr($class, strlen(ROOT_NS) + 1)) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

// ---------------------------------------------------------------------------------------------
// Discovery

/** @var array<string, ReflectionClass<object>> $classes FQCN => reflection, public API only */
$classes = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($srcDir, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    $relative = substr($file->getPathname(), strlen($srcDir) + 1);
    if (!str_ends_with($relative, '.php') || str_starts_with($relative, 'Internal/')) {
        continue;
    }
    $fqcn = ROOT_NS . '\\' . str_replace('/', '\\', substr($relative, 0, -4));
    if (!class_exists($fqcn) && !interface_exists($fqcn) && !enum_exists($fqcn)) {
        fwrite(STDERR, "warning: {$relative} does not declare {$fqcn}\n");
        continue;
    }
    $class = new ReflectionClass($fqcn);
    if (Doc::parse($class->getDocComment())->has('internal')) {
        continue;
    }
    $classes[$fqcn] = $class;
}
ksort($classes);

// ---------------------------------------------------------------------------------------------
// Docblock parsing

final class Doc
{
    /** @param list<array{name: string, body: string}> $tags */
    private function __construct(public readonly string $text, public readonly array $tags) {}

    public static function parse(string|false $comment): self
    {
        if ($comment === false) {
            return new self('', []);
        }
        $comment = preg_replace('~^/\*\*|\*/$~', '', trim($comment));
        $lines = [];
        foreach (explode("\n", $comment) as $line) {
            $line = preg_replace('~^\s*\* ?~', '', rtrim($line));
            $lines[] = preg_match('~^\s*\*$~', $line) ? '' : $line;
        }
        $text = [];
        $tags = [];
        foreach ($lines as $line) {
            if (preg_match('~^\s*@([\w-]+)\s*(.*)$~', $line, $m)) {
                $tags[] = ['name' => $m[1], 'body' => $m[2]];
            } elseif ($tags !== []) {
                $tags[count($tags) - 1]['body'] .= "\n" . $line;
            } else {
                $text[] = $line;
            }
        }
        foreach ($tags as &$tag) {
            $tag['body'] = rtrim($tag['body']);
        }

        return new self(trim(implode("\n", $text)), $tags);
    }

    public function has(string $name): bool
    {
        return $this->all($name) !== [];
    }

    /** @return list<string> */
    public function all(string $name): array
    {
        return array_values(array_map(
            static fn (array $t): string => $t['body'],
            array_filter($this->tags, static fn (array $t): bool => $t['name'] === $name),
        ));
    }

    /** @return array<string, array{type: string, text: string}> keyed by parameter name without `$` */
    public function params(): array
    {
        $params = [];
        foreach ($this->all('param') as $body) {
            [$type, $rest] = self::splitType($body);
            if (preg_match('~^(?:\.\.\.)?\$(\w+)\s*(.*)$~s', $rest, $m)) {
                $params[$m[1]] = ['type' => $type, 'text' => self::flatten($m[2])];
            }
        }

        return $params;
    }

    /** @return array{type: string, text: string}|null */
    public function returns(): ?array
    {
        $body = $this->all('return')[0] ?? null;
        if ($body === null) {
            return null;
        }
        [$type, $rest] = self::splitType($body);

        return ['type' => $type, 'text' => self::flatten($rest)];
    }

    /** @return list<array{type: string, text: string}> */
    public function throws(): array
    {
        return array_map(static function (string $body): array {
            [$type, $rest] = self::splitType($body);

            return ['type' => $type, 'text' => self::flatten($rest)];
        }, $this->all('throws'));
    }

    /**
     * Splits a tag body into its leading type (which may contain spaces and line breaks inside
     * brackets, e.g. `array{lat: float, lon: float}`) and the rest.
     *
     * @return array{string, string}
     */
    public static function splitType(string $body): array
    {
        $depth = 0;
        $length = strlen($body);
        for ($i = 0; $i < $length; $i++) {
            $char = $body[$i];
            if (str_contains('<({[', $char)) {
                $depth++;
            } elseif (str_contains('>)}]', $char) && !($char === '>' && $i > 0 && $body[$i - 1] === '-')) {
                $depth--;
            } elseif ($depth === 0 && ctype_space($char)) {
                break;
            }
        }
        $type = preg_replace('~\s+~', ' ', substr($body, 0, $i));

        return [trim((string) $type), trim(substr($body, $i))];
    }

    public static function flatten(string $text): string
    {
        return trim((string) preg_replace('~\s+~', ' ', $text));
    }
}

// ---------------------------------------------------------------------------------------------
// Rendering helpers

/** Short names for the SDK's own classes, e.g. `Kmw\Sdk\Exception\ApiException` => `ApiException`. */
function short(string $type): string
{
    return (string) preg_replace('~\\\\?' . preg_quote(ROOT_NS, '~') . '\\\\(?:\w+\\\\)*~', '', $type);
}

function typeOf(?ReflectionType $type): string
{
    return $type === null ? '' : short((string) $type);
}

/** Inline Markdown: `{@see X}` => `X` as code; `<` outside code spans escaped. */
function md(string $text): string
{
    $text = (string) preg_replace('~\{@(?:see|link)\s+([^}\s]+)\s*\}~', '`$1`', $text);
    $parts = preg_split('~(```.*?```|`[^`\n]*`)~s', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($parts as $i => $part) {
        if ($i % 2 === 0) {
            $part = str_replace('<', '&lt;', $part);
            // Python-Markdown needs a blank line between a paragraph and a list; docblocks often omit it.
            $parts[$i] = (string) preg_replace('~^((?![-*] |\d+\. )\S[^\n]*)\n(?=(?:[-*]|\d+\.) )~m', "$1\n\n", $part);
        }
    }

    return implode('', $parts);
}

function code(string $type): string
{
    $type = short($type);

    return $type === '' ? '' : (str_contains($type, '`') ? "``{$type}``" : "`{$type}`");
}

function summary(string $text): string
{
    $paragraph = Doc::flatten(explode("\n\n", $text)[0]);
    if (preg_match('~^(.+?\.)(?:\s|$)~', $paragraph, $m)) {
        $paragraph = $m[1];
    }

    return md(str_replace('|', '\\|', $paragraph));
}

function literal(mixed $value): string
{
    return match (true) {
        $value === null => 'null',
        is_bool($value) => $value ? 'true' : 'false',
        is_int($value), is_float($value) => var_export($value, true),
        is_string($value) => "'" . addcslashes($value, "'\\") . "'",
        $value instanceof UnitEnum => short($value::class) . '::' . $value->name,
        is_array($value) => $value === [] ? '[]' : (array_is_list($value)
            ? '[' . implode(', ', array_map('literal', $value)) . ']'
            : '[' . implode(', ', array_map(
                static fn ($k, $v): string => literal($k) . ' => ' . literal($v),
                array_keys($value),
                $value,
            )) . ']'),
        is_object($value) => 'new ' . short($value::class) . '()',
        default => var_export($value, true),
    };
}

function defaultOf(ReflectionParameter $param): string
{
    if ($param->isDefaultValueConstant()) {
        return short((string) $param->getDefaultValueConstantName());
    }

    return literal($param->getDefaultValue());
}

/** @param ReflectionClass<object> $class */
function kindOf(ReflectionClass $class): string
{
    return match (true) {
        $class->isInterface() => 'interface',
        $class->isEnum() => 'enum',
        $class->isTrait() => 'trait',
        default => trim(($class->isAbstract() ? 'abstract ' : '') . ($class->isFinal() ? 'final ' : '')
            . ($class->isReadOnly() ? 'readonly ' : '') . 'class'),
    };
}

/** @param ReflectionClass<object> $class */
function pagePath(ReflectionClass $class): string
{
    return str_replace('\\', '/', substr($class->getName(), strlen(ROOT_NS) + 1)) . '.md';
}

function relativeLink(string $from, string $to): string
{
    $fromParts = explode('/', dirname($from));
    $toParts = explode('/', $to);
    $fromParts = $fromParts === ['.'] ? [] : $fromParts;
    while ($fromParts !== [] && count($toParts) > 1 && $fromParts[0] === $toParts[0]) {
        array_shift($fromParts);
        array_shift($toParts);
    }

    return str_repeat('../', count($fromParts)) . implode('/', $toParts);
}

function signature(ReflectionMethod $method): string
{
    $modifiers = implode(' ', Reflection::getModifierNames($method->getModifiers()));
    $params = [];
    foreach ($method->getParameters() as $param) {
        $p = '';
        if ($param->isPromoted()) {
            $p .= 'public ' . ((new ReflectionProperty($param->getDeclaringClass()->getName(), $param->getName()))->isReadOnly() ? 'readonly ' : '');
        }
        $type = typeOf($param->getType());
        $p .= ($type !== '' ? $type . ' ' : '') . ($param->isVariadic() ? '...' : '') . ($param->isPassedByReference() ? '&' : '') . '$' . $param->getName();
        if ($param->isDefaultValueAvailable()) {
            $p .= ' = ' . defaultOf($param);
        }
        $params[] = $p;
    }
    $return = $method->hasReturnType() ? ': ' . typeOf($method->getReturnType()) : '';
    $head = "{$modifiers} function {$method->getName()}(";
    $oneLine = $head . implode(', ', $params) . ')' . $return;
    if (strlen($oneLine) <= 100) {
        return $oneLine;
    }

    return $head . "\n    " . implode(",\n    ", $params) . ",\n)" . $return;
}

/** @param array<string, ReflectionClass<object>> $classes */
function classLink(string $name, string $fromPage, array $classes): string
{
    $name = ltrim($name, '\\');
    if (isset($classes[$name])) {
        return '[`' . short($name) . '`](' . relativeLink($fromPage, pagePath($classes[$name])) . ')';
    }

    return '`\\' . $name . '`';
}

// ---------------------------------------------------------------------------------------------
// Pages

/**
 * @param ReflectionClass<object> $class
 * @param array<string, ReflectionClass<object>> $classes
 */
function renderClass(ReflectionClass $class, array $classes): string
{
    $page = pagePath($class);
    $doc = Doc::parse($class->getDocComment());
    $out = [];
    $out[] = '# ' . $class->getShortName();
    $out[] = '';
    $out[] = '```php';
    $declaration = 'namespace ' . $class->getNamespaceName() . ";\n\n" . kindOf($class) . ' ' . $class->getShortName();
    if ($class->isEnum()) {
        $backing = (new ReflectionEnum($class->getName()))->getBackingType();
        $declaration .= $backing !== null ? ': ' . $backing : '';
    }
    $out[] = $declaration;
    $out[] = '```';
    $out[] = '';

    $related = [];
    $parent = $class->getParentClass();
    if ($parent !== false) {
        $related[] = 'Extends ' . classLink($parent->getName(), $page, $classes) . '.';
    }
    $interfaces = $class->isInterface()
        ? $class->getInterfaceNames()
        : array_diff($class->getInterfaceNames(), $parent !== false ? $parent->getInterfaceNames() : []);
    $interfaces = array_filter($interfaces, static fn (string $i): bool => !in_array($i, ['UnitEnum', 'BackedEnum', 'Stringable'], true));
    if ($interfaces !== []) {
        $verb = $class->isInterface() ? 'Extends' : 'Implements';
        $related[] = $verb . ' ' . implode(', ', array_map(static fn ($i) => classLink($i, $page, $classes), $interfaces)) . '.';
    }
    $subclasses = array_filter($classes, static fn (ReflectionClass $c): bool => $c->getName() !== $class->getName()
        && ($c->getParentClass() !== false && $c->getParentClass()->getName() === $class->getName()
            || in_array($class->getName(), $class->isInterface() ? $c->getInterfaceNames() : [], true)
            && ($c->getParentClass() === false || !in_array($class->getName(), $c->getParentClass()->getInterfaceNames(), true))));
    if ($subclasses !== []) {
        $related[] = ($class->isInterface() ? 'Implemented by ' : 'Subclasses: ')
            . implode(', ', array_map(static fn (ReflectionClass $c) => classLink($c->getName(), $page, $classes), $subclasses)) . '.';
    }
    if ($related !== []) {
        $out[] = implode(' ', $related);
        $out[] = '';
    }

    if ($doc->text !== '') {
        $out[] = md($doc->text);
        $out[] = '';
    }

    // Array shapes (Shapes.php).
    $shapes = $doc->all(PHPDOC_SHAPE_TAG);
    if ($shapes !== []) {
        $out[] = '## Types';
        $out[] = '';
        foreach ($shapes as $body) {
            if (!preg_match('~^(\w+)\s+(.*)$~s', $body, $m)) {
                continue;
            }
            $out[] = "### {$m[1]}";
            $out[] = '';
            $out[] = '```php';
            $out[] = $m[1] . ' = ' . rtrim($m[2]);
            $out[] = '```';
            $out[] = '';
        }
    }

    // Enum cases.
    if ($class->isEnum()) {
        $enum = new ReflectionEnum($class->getName());
        $out[] = '## Cases';
        $out[] = '';
        foreach ($enum->getCases() as $case) {
            $value = $case instanceof ReflectionEnumBackedCase ? ' = ' . literal($case->getBackingValue()) : '';
            $caseDoc = Doc::parse($case->getDocComment());
            $out[] = "- `{$case->getName()}{$value}`" . ($caseDoc->text !== '' ? ': ' . md(Doc::flatten($caseDoc->text)) : '');
        }
        $out[] = '';
    }

    // Constants.
    $constants = array_filter(
        $class->getReflectionConstants(ReflectionClassConstant::IS_PUBLIC),
        static fn (ReflectionClassConstant $c): bool => !$c->isEnumCase()
            && $c->getDeclaringClass()->getName() === $class->getName()
            && !Doc::parse($c->getDocComment())->has('internal'),
    );
    if ($constants !== []) {
        $out[] = '## Constants';
        $out[] = '';
        foreach ($constants as $constant) {
            $out[] = '### ' . $constant->getName() . ' {: #' . strtolower($constant->getName()) . ' }';
            $out[] = '';
            $out[] = '```php';
            $out[] = 'const ' . $constant->getName() . ' = ' . literal($constant->getValue());
            $out[] = '```';
            $out[] = '';
            $constDoc = Doc::parse($constant->getDocComment());
            if ($constDoc->text !== '') {
                $out[] = md($constDoc->text);
                $out[] = '';
            }
        }
    }

    // Public properties (including promoted constructor parameters).
    $constructor = $class->getConstructor();
    $constructorParams = $constructor !== null ? Doc::parse($constructor->getDocComment())->params() : [];
    $properties = array_filter(
        $class->getProperties(ReflectionProperty::IS_PUBLIC),
        static fn (ReflectionProperty $p): bool => $p->getDeclaringClass()->getName() === $class->getName() && !$p->isStatic(),
    );
    if ($properties !== []) {
        $out[] = '## Properties';
        $out[] = '';
        foreach ($properties as $property) {
            $propDoc = Doc::parse($property->getDocComment());
            $var = $propDoc->all('var')[0] ?? null;
            [$docType, $varText] = $var !== null ? Doc::splitType($var) : ['', ''];
            $fromConstructor = $constructorParams[$property->getName()] ?? null;
            $type = $docType !== '' ? $docType : (($fromConstructor['type'] ?? '') ?: typeOf($property->getType()));
            $text = $propDoc->text !== '' ? $propDoc->text : ($fromConstructor['text'] ?? '');
            $text = $text !== '' ? $text : Doc::flatten($varText);
            $readonly = $property->isReadOnly() ? ' (read-only)' : '';
            $out[] = '- **`$' . $property->getName() . '`** ' . code($type) . $readonly . ($text !== '' ? ': ' . md(Doc::flatten($text)) : '');
        }
        $out[] = '';
    }

    // Public methods declared in this class.
    $methods = array_filter(
        $class->getMethods(ReflectionMethod::IS_PUBLIC),
        static function (ReflectionMethod $m) use ($class): bool {
            if ($m->getDeclaringClass()->getName() !== $class->getName() || str_starts_with($m->getName(), '__') && !$m->isConstructor()) {
                return false;
            }
            if ($class->isEnum() && in_array($m->getName(), ['cases', 'from', 'tryFrom'], true)) {
                return false;
            }

            return !Doc::parse($m->getDocComment())->has('internal');
        },
    );
    usort($methods, static fn (ReflectionMethod $a, ReflectionMethod $b): int => ($b->isConstructor() <=> $a->isConstructor()) ?: $a->getStartLine() <=> $b->getStartLine());
    if ($methods !== []) {
        $out[] = '## Methods';
        $out[] = '';
        foreach ($methods as $method) {
            $methodDoc = Doc::parse($method->getDocComment());
            $out[] = '### ' . $method->getName() . '() {: #' . strtolower($method->getName()) . ' }';
            $out[] = '';
            $out[] = '```php';
            $out[] = signature($method);
            $out[] = '```';
            $out[] = '';
            if ($methodDoc->text !== '') {
                $out[] = md($methodDoc->text);
                $out[] = '';
            }
            $docParams = $methodDoc->params();
            $paramLines = [];
            foreach ($method->getParameters() as $param) {
                $info = $docParams[$param->getName()] ?? null;
                $type = $info !== null && $info['type'] !== '' ? $info['type'] : typeOf($param->getType());
                $text = $info['text'] ?? '';
                $paramLines[] = '- `$' . $param->getName() . '` ' . code($type) . ($text !== '' ? ': ' . md($text) : '');
            }
            if ($paramLines !== []) {
                $out[] = '**Parameters**';
                $out[] = '';
                array_push($out, ...$paramLines);
                $out[] = '';
            }
            $return = $methodDoc->returns();
            if (!$method->isConstructor() && ($return !== null || $method->hasReturnType())) {
                $type = $return !== null && $return['type'] !== '' ? $return['type'] : typeOf($method->getReturnType());
                if ($type !== 'void') {
                    $out[] = '**Returns** ' . code($type) . ($return !== null && $return['text'] !== '' ? ': ' . md($return['text']) : '');
                    $out[] = '';
                }
            }
            $throws = $methodDoc->throws();
            if ($throws !== []) {
                $out[] = '**Throws**';
                $out[] = '';
                foreach ($throws as $throw) {
                    $names = array_map(static fn (string $t) => classLink(resolveName($t, $class), $page, $classes), explode('|', $throw['type']));
                    $out[] = '- ' . implode(' \| ', $names) . ($throw['text'] !== '' ? ': ' . md($throw['text']) : '');
                }
                $out[] = '';
            }
        }
    }

    return implode("\n", $out);
}

/**
 * Resolves a class name from a docblock against the `use` statements of the declaring file.
 *
 * @param ReflectionClass<object> $context
 */
function resolveName(string $name, ReflectionClass $context): string
{
    if (str_starts_with($name, '\\')) {
        return substr($name, 1);
    }
    static $uses = [];
    $file = (string) $context->getFileName();
    if (!isset($uses[$file])) {
        $uses[$file] = [];
        preg_match_all('~^use\s+([\w\\\\]+)(?:\s+as\s+(\w+))?;~m', (string) file_get_contents($file), $m, PREG_SET_ORDER);
        foreach ($m as $use) {
            $alias = $use[2] ?? '';
            $uses[$file][$alias !== '' ? $alias : substr(strrchr('\\' . $use[1], '\\'), 1)] = $use[1];
        }
    }
    $first = explode('\\', $name)[0];
    if (isset($uses[$file][$first])) {
        return $uses[$file][$first] . substr($name, strlen($first));
    }
    $candidate = $context->getNamespaceName() . '\\' . $name;

    return class_exists($candidate) || interface_exists($candidate) ? $candidate : $name;
}

/** @param array<string, ReflectionClass<object>> $classes */
function renderIndex(array $classes): string
{
    $groups = [];
    foreach ($classes as $class) {
        $namespace = $class->getNamespaceName();
        $groups[$namespace][] = $class;
    }
    ksort($groups);
    $out = [
        '# PHP API reference',
        '',
        'Generated from the docblocks of the `kmw/sdk` package (namespace `Kmw\\Sdk`). Start with',
        '[`Kachelmann`](Kachelmann.md), the client. Array shapes of all results are listed in',
        '[`Shapes`](Shapes.md).',
        '',
    ];
    foreach ($groups as $namespace => $members) {
        $out[] = '## ' . str_replace('\\', '\\\\', $namespace);
        $out[] = '';
        $out[] = '| Name | Kind | Summary |';
        $out[] = '| --- | --- | --- |';
        foreach ($members as $class) {
            $out[] = '| [`' . $class->getShortName() . '`](' . pagePath($class) . ') | ' . kindOf($class) . ' | '
                . summary(Doc::parse($class->getDocComment())->text) . ' |';
        }
        $out[] = '';
    }

    return implode("\n", $out);
}

// ---------------------------------------------------------------------------------------------
// Output

if (is_dir($outDir)) {
    $old = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($outDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($old as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
}

/** @param string $content */
function write(string $path, string $content): void
{
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0o777, true);
    }
    file_put_contents($path, rtrim($content) . "\n");
}

write("{$outDir}/index.md", renderIndex($classes));
$navRoot = [];
$navSub = [];
foreach ($classes as $class) {
    write("{$outDir}/" . pagePath($class), renderClass($class, $classes));
    $path = pagePath($class);
    if (str_contains($path, '/')) {
        $navSub[dirname($path)][] = basename($path);
    } else {
        $navRoot[] = $path;
    }
}
$nav = "nav:\n  - index.md\n";
foreach ($navRoot as $path) {
    $nav .= "  - {$path}\n";
}
foreach ($navSub as $dir => $paths) {
    $nav .= "  - {$dir}:\n";
    foreach ($paths as $path) {
        $nav .= "      - {$dir}/{$path}\n";
    }
}
write("{$outDir}/.nav.yml", $nav);

printf("%d classes written to %s\n", count($classes), $outDir);
