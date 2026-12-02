<?php

declare(strict_types=1);

namespace Drupal\neo_color;

/**
 * Rewrites `base` palette utilities to `neutral` in the text of one file.
 *
 * The 2.0 release renamed the `base` palette to `neutral`, and `base-*`
 * utilities no longer generate. This is the string work behind
 * `drush neo:color:migrate-neutral`, kept free of Drupal so it is unit
 * tested on its own.
 *
 * What it rewrites:
 *
 * - palette utilities, `<prefix>-base` with a shade, `-content`, `-hover`,
 *   `-fixed` or `/<opacity>`, under any variant or `!`: `bg-base-100`,
 *   `md:hover:text-base-500/50`, `border-t-base-200!`;
 * - the bare tokens `bg-base`, `border-base` and the other prefixes;
 * - bare `text-base`, judged by the class list it belongs to (see
 *   judgeTextBase());
 * - `--color-base` and `--color-base-*` CSS variables;
 * - a string that is exactly a shade value (`'base-900'`, `color: base-900`
 *   in YAML), as a color element stores it;
 * - neo_base's form field color family, `form-item-base` (variables,
 *   utilities and the classes that read it), to `form-item-neutral`.
 *
 * What it only reports: class names assembled in code (`'bg-' ~ role`), a
 * `<prefix>-base-` token none of the rules match, and a literal `'base'` in
 * code, which may name the palette or the scheme role.
 */
final class NeutralClassRewriter {

  /**
   * Rewritten: what renders today, under the new name.
   */
  public const CHANGED = 'changed';

  /**
   * Rewritten to the color, but worth a look.
   *
   * A bare `text-base` whose class list does not say whether it meant the
   * color or the size.
   */
  public const REVIEW = 'review';

  /**
   * Left alone: a bare `text-base` that meant the 1rem font size.
   */
  public const KEPT = 'kept';

  /**
   * Not rewritten: needs a person.
   */
  public const MANUAL = 'manual';

  /**
   * The utility prefixes that take a color: Tailwind's and neo_base's.
   */
  private const PREFIXES = [
    'bg',
    'text',
    'border',
    'border-x',
    'border-y',
    'border-t',
    'border-r',
    'border-b',
    'border-l',
    'border-s',
    'border-e',
    'ring',
    'ring-offset',
    'inset-ring',
    'divide',
    'outline',
    'decoration',
    'fill',
    'stroke',
    'from',
    'via',
    'to',
    'shadow',
    'inset-shadow',
    'drop-shadow',
    'text-shadow',
    'accent',
    'caret',
    'placeholder',
    // neo_base's button utilities take a color too: `btn-base`,
    // `btn-outline-base`, `btn-text-base`.
    'btn',
    'btn-outline',
    'btn-text',
    // And its form field colors: `form-item-base-base-0`,
    // `form-item-border-base-300`.
    'form-item-base',
    'form-item-border',
  ];

  /**
   * The form field color family of neo_base, renamed with the palette.
   *
   * `--form-item-base*`, `--color-form-item-base*`, `bg-form-item-base-50`
   * and the `form-item-base-<color>` utility all become `form-item-neutral`.
   */
  private const FORM_ITEM = '/(?<![A-Za-z0-9_])form-item-base(?![A-Za-z0-9_])/';

  /**
   * Names that look like a `base` color utility but are not one.
   *
   * `btn-base-text` is neo_base's shared base for the text button styles.
   */
  private const NOT_COLORS = ['btn-base-text'];

  /**
   * A shade id.
   */
  private const SHADE = '(?:0|50|[1-9]00|950)';

  /**
   * File extensions whose literal `'base'` strings are code worth checking.
   */
  private const CODE = [
    'php',
    'module',
    'theme',
    'inc',
    'install',
    'ts',
    'tsx',
    'js',
    'mjs',
    'twig',
  ];

  /**
   * How far around a token the class list is looked for, in bytes.
   */
  private const REACH = 2000;

  /**
   * Matches a palette utility: group 1 is the prefix, group 2 the suffix.
   */
  private string $utility;

  /**
   * Matches a `<prefix>-base-` token, recognized or not.
   */
  private string $loose;

  /**
   * Matches a color class name assembled in code.
   */
  private string $dynamic;

  /**
   * Matches a string that is exactly a shade value; group 2 is the shade.
   */
  private string $quotedShade;

  /**
   * Matches a YAML scalar that is exactly a shade value; group 2 the shade.
   */
  private string $yamlShade;

  public function __construct() {
    $prefixes = self::PREFIXES;
    usort($prefixes, fn ($a, $b) => strlen($b) <=> strlen($a));
    $prefix = implode('|', array_map(
      fn ($p) => preg_quote($p, '/'),
      $prefixes,
    ));
    $shade = self::SHADE;
    $tail = "(?:-$shade(?:-content)?|-content|-hover(?:-content)?)";
    $suffix = "(?:$tail|-fixed$tail?)?";
    $this->utility = "/(?<![\\w-])($prefix)-base($suffix)(?![\\w-])/";
    $this->loose = "/(?<![\\w-])(?:$prefix)-base(?=-)/";
    $this->dynamic = "/(?<![\\w-])(?:$prefix)-"
      . "(?:['\"`]\\s*(?:~|\\.|\\+)|\\{\\{|\\$\\{|\\{\\$|\\$[A-Za-z_]|#\\{)/";
    $value = "(?:$shade(?:-content)?|content|hover(?:-content)?)";
    $this->quotedShade = "/(['\"`])base-($value)\\1/";
    $this->yamlShade = "/^([ \\t]*(?:-[ \\t]+|[\\w.\\-]+:[ \\t]+))"
      . "base-($value)[ \\t]*$/m";
  }

  /**
   * Rewrites a file's contents.
   *
   * @param string $source
   *   The file's contents.
   * @param string $extension
   *   The file's extension, without the dot.
   *
   * @return array{contents: string, rows: list<array{status: string, line: int, change: string, note: string, leftover: bool}>}
   *   The rewritten contents, and one row per change made, kept or reported,
   *   in file order. `leftover` marks what neo_color 2.0 no longer generates
   *   (a `base` utility, variable or stored value); it is FALSE for bare
   *   `text-base`, which 2.0 makes Tailwind's 1rem size, and for the code
   *   heuristics, which are only worth a look.
   */
  public function rewrite(string $source, string $extension): array {
    $edits = [];
    $rows = [];
    $recognized = [];

    preg_match_all($this->utility, $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($matches as $match) {
      [$token, $offset] = $match[0];
      $recognized[$offset] = TRUE;
      $prefix = $match[1][0] === 'form-item-base'
        ? 'form-item-neutral'
        : $match[1][0];
      $new = $prefix . '-neutral' . $match[2][0];
      $change = "$token → $new";
      $after = $source[$offset + strlen($token)] ?? '';
      if ($match[1][0] === 'text' && $match[2][0] === '' && $after !== '/') {
        [$status, $note] = $this->judgeTextBase($source, $offset);
        if ($status === self::KEPT) {
          $rows[$offset][] = [$status, 'text-base kept', $note, FALSE];
          continue;
        }
        $edits[$offset] = [strlen($token), $new];
        $rows[$offset][] = [$status, $change, $note, FALSE];
        continue;
      }
      $edits[$offset] = [strlen($token), $new];
      $rows[$offset][] = [self::CHANGED, $change, 'Palette utility.', TRUE];
    }

    preg_match_all('/--color-base(?!\w)/', $source, $matches, PREG_OFFSET_CAPTURE);
    foreach ($matches[0] as [$token, $offset]) {
      $edits[$offset] = [strlen($token), '--color-neutral'];
      $rows[$offset][] = [
        self::CHANGED,
        "$token → --color-neutral",
        'CSS variable.',
        TRUE,
      ];
    }

    preg_match_all(self::FORM_ITEM, $source, $matches, PREG_OFFSET_CAPTURE);
    foreach ($matches[0] as [$token, $offset]) {
      // A `form-item-base-base-0` utility was rewritten whole above.
      if (isset($edits[$offset])) {
        continue;
      }
      $edits[$offset] = [strlen($token), 'form-item-neutral'];
      $rows[$offset][] = [
        self::CHANGED,
        'form-item-base → form-item-neutral',
        'neo_base form field color.',
        TRUE,
      ];
    }

    $shades = [$this->quotedShade];
    if (in_array($extension, ['yml', 'yaml'], TRUE)) {
      $shades[] = $this->yamlShade;
    }
    foreach ($shades as $pattern) {
      preg_match_all($pattern, $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
      foreach ($matches as $match) {
        $offset = $match[1][1] + strlen($match[1][0]);
        $value = 'base-' . $match[2][0];
        $edits[$offset] = [strlen($value), 'neutral-' . $match[2][0]];
        $rows[$offset][] = [
          self::CHANGED,
          "$value → neutral-{$match[2][0]}",
          'Stored color value.',
          TRUE,
        ];
      }
    }

    preg_match_all($this->loose, $source, $matches, PREG_OFFSET_CAPTURE);
    foreach ($matches[0] as [, $offset]) {
      if (!isset($recognized[$offset]) && !$this->isNotColor($source, $offset)) {
        $rows[$offset][] = [
          self::MANUAL,
          $this->line($source, $offset),
          'A `base` utility the codemod does not recognize.',
          TRUE,
        ];
      }
    }

    preg_match_all($this->dynamic, $source, $matches, PREG_OFFSET_CAPTURE);
    foreach ($matches[0] as [, $offset]) {
      $rows[$offset][] = [
        self::MANUAL,
        $this->line($source, $offset),
        'Color class assembled in code: make sure the value cannot be `base`.',
        FALSE,
      ];
    }

    if (in_array($extension, self::CODE, TRUE)) {
      preg_match_all('/([\'"])base\1/', $source, $matches, PREG_OFFSET_CAPTURE);
      foreach ($matches[0] as [, $offset]) {
        if (!$this->nearColor($source, $offset)) {
          continue;
        }
        $rows[$offset][] = [
          self::MANUAL,
          $this->line($source, $offset),
          'Literal `base`: may name the palette or the scheme role.',
          FALSE,
        ];
      }
    }

    krsort($edits);
    $contents = $source;
    foreach ($edits as $offset => [$length, $replacement]) {
      $contents = substr_replace($contents, $replacement, $offset, $length);
    }

    ksort($rows);
    $list = [];
    foreach ($rows as $offset => $entries) {
      $line = substr_count($source, "\n", 0, $offset) + 1;
      foreach ($entries as [$status, $change, $note, $leftover]) {
        $list[] = [
          'status' => $status,
          'line' => $line,
          'change' => $change,
          'note' => $note,
          'leftover' => $leftover,
        ];
      }
    }
    return ['contents' => $contents, 'rows' => $list];
  }

  /**
   * Finds the `base` color tokens in a stored value, without rewriting.
   *
   * @param string $value
   *   A config or prop value.
   *
   * @return string[]
   *   The tokens: utilities, CSS variables and whole shade values.
   */
  public function find(string $value): array {
    $found = [];
    if (preg_match_all($this->utility, $value, $matches)) {
      // Bare `text-base` is Tailwind's 1rem in 2.0, not a leftover.
      $found = array_values(array_diff($matches[0], ['text-base']));
    }
    if (preg_match_all('/--color-base(?!\w)[\w-]*/', $value, $matches)) {
      $found = array_merge($found, $matches[0]);
    }
    $color = '(?:' . self::SHADE . '(?:-content)?|content|hover(?:-content)?)';
    if (preg_match('/^base-' . $color . '$/', $value)) {
      $found[] = $value;
    }
    if (preg_match_all('/[\w-]*form-item-base(?![A-Za-z0-9_])[\w-]*/', $value, $matches)) {
      $found = array_merge($found, $matches[0]);
    }
    return array_values(array_unique($found));
  }

  /**
   * Decides whether a bare `text-base` meant the color or the font size.
   *
   * Today `text-base` is always the base color: nothing ever rendered it as
   * 1rem. The class list it belongs to tells which the author meant. A
   * sibling under the same variant is the strong signal, because two of a
   * kind there conflict: a font size beside it (`text-lg text-base`) means
   * it was the color; a color beside it (`text-default/70 text-base`) means
   * it was the size. A sibling under another variant is the weak signal,
   * read the other way: `text-sm md:text-base` is a responsive size ramp,
   * `text-base hover:text-primary` a color with a hover color. Weak signals
   * decide only when there is no strong one.
   *
   * A `text-base` in a ternary branch (`md ? 'font-bold text-base'`) is
   * also judged by the sibling branches it stands in for, read directly: a
   * ladder of `text-xl`, `text-lg`, `text-sm` branches makes it a size; a
   * `text-black` branch makes it a color.
   *
   * @param string $source
   *   The file's contents.
   * @param int $offset
   *   Where the `text-base` utility starts.
   *
   * @return array{0: string, 1: string}
   *   The row status (CHANGED, REVIEW or KEPT) and why.
   */
  private function judgeTextBase(string $source, int $offset): array {
    $variant = $this->variantBefore($source, $offset);
    $strong = $weak = ['size' => FALSE, 'color' => FALSE];
    [$list, $alternatives] = $this->classList($source, $offset);
    foreach ($alternatives as $token) {
      [$tokenVariant, $utility] = $this->parse($token);
      $kind = $this->kind($utility);
      if ($kind !== NULL && $tokenVariant === $variant) {
        // The branch it replaces is the same kind of thing.
        $strong[$kind] = TRUE;
      }
    }
    $self = FALSE;
    foreach ($list as $token) {
      [$tokenVariant, $utility] = $this->parse($token);
      if ($utility === 'text-base' && $tokenVariant === $variant && !$self) {
        $self = TRUE;
        continue;
      }
      $kind = $this->kind($utility);
      if ($kind === NULL) {
        continue;
      }
      if ($tokenVariant === $variant) {
        // A size beside it is evidence for the color, and the other way.
        $strong[$kind === 'size' ? 'color' : 'size'] = TRUE;
      }
      else {
        $weak[$kind] = TRUE;
      }
    }

    $evidence = $strong['size'] || $strong['color'] ? $strong : $weak;
    if ($evidence['size'] && !$evidence['color']) {
      return [
        self::KEPT,
        'A color class beside it: kept as the 1rem font size.',
      ];
    }
    if ($evidence['color'] && !$evidence['size']) {
      return [
        self::CHANGED,
        'A font size class beside it: it was the color.',
      ];
    }
    $why = $evidence['size']
      ? 'Both a size and a color class beside it'
      : 'No size or color class beside it';
    return [
      self::REVIEW,
      "$why: rewritten to the color it renders today. Keep `text-base` if it meant 1rem.",
    ];
  }

  /**
   * Returns the class list a token belongs to.
   *
   * Tried in order: the `@apply` line, the `class="..."` attribute, the
   * array or argument list the token's string sits in (a multi-line Twig or
   * PHP array, `classList.add(...)`), the quoted string, the line.
   *
   * In an array, a string that is a ternary branch (`cond ? 'a b'`) may or
   * may not apply. When the token's own string is one, the other branches
   * are returned as its alternatives rather than its class list.
   *
   * @param string $source
   *   The file's contents.
   * @param int $offset
   *   Where the token starts.
   *
   * @return array{0: string[], 1: string[]}
   *   The class tokens applied with it, the token itself included; and the
   *   tokens of the branches it is an alternative to.
   */
  private function classList(string $source, int $offset): array {
    $start = max(0, $offset - self::REACH);
    $before = substr($source, $start, $offset - $start);

    $apply = strrpos($before, '@apply');
    if ($apply !== FALSE && strpbrk(substr($before, $apply), ";{}\n") === FALSE) {
      $from = $start + $apply + 6;
      $end = $offset + strcspn($source, ";}\n", $offset);
      return [$this->split(substr($source, $from, $end - $from)), []];
    }

    $attribute = '/\bclass(?:Name)?\s*=\s*(["\'`])/';
    if (preg_match_all($attribute, $before, $matches, PREG_OFFSET_CAPTURE)) {
      [$quote, $at] = end($matches[1]);
      $open = $start + $at + 1;
      $inside = !str_contains(substr($source, $open, $offset - $open), $quote);
      $close = strpos($source, $quote, $offset);
      if ($inside && $close !== FALSE) {
        return [$this->split(substr($source, $open, $close - $open)), []];
      }
    }

    $bracket = $this->bracket($source, $offset);
    if ($bracket !== NULL) {
      $list = $this->arrayClassList($source, $bracket, $offset);
      if ($list !== NULL) {
        return $list;
      }
    }

    $lineStart = strrpos($before, "\n");
    $lineStart = $lineStart === FALSE ? $start : $start + $lineStart + 1;
    $lineEnd = $offset + strcspn($source, "\n", $offset);
    $line = substr($source, $lineStart, $lineEnd - $lineStart);
    $at = $offset - $lineStart;
    if (preg_match_all('/[\'"`]/', substr($line, 0, $at), $matches, PREG_OFFSET_CAPTURE)) {
      [$quote, $open] = end($matches[0]);
      $close = strpos($line, $quote, $at);
      if ($close !== FALSE) {
        return [$this->split(substr($line, $open + 1, $close - $open - 1)), []];
      }
    }
    return [$this->split($line), []];
  }

  /**
   * Returns the class list of a token in an array or argument list.
   *
   * @param string $source
   *   The file's contents.
   * @param array{0: int, 1: int} $bracket
   *   The offsets of the opening and closing bracket.
   * @param int $offset
   *   Where the token starts.
   *
   * @return array{0: string[], 1: string[]}|null
   *   As classList(), or NULL when the list holds no strings.
   */
  private function arrayClassList(string $source, array $bracket, int $offset): ?array {
    $from = $bracket[0] + 1;
    $inner = substr($source, $from, $bracket[1] - $from);
    $pattern = '/\'[^\'\n]*\'|"[^"\n]*"|`[^`]*`/';
    if (!preg_match_all($pattern, $inner, $matches, PREG_OFFSET_CAPTURE)) {
      return NULL;
    }
    $own = NULL;
    $strings = [];
    foreach ($matches[0] as [$string, $at]) {
      $start = $from + $at;
      $previous = rtrim(substr($inner, 0, $at));
      $branch = in_array(substr($previous, -1), ['?', ':'], TRUE);
      $tokens = $this->split(substr($string, 1, -1));
      if ($offset > $start && $offset < $start + strlen($string)) {
        $own = count($strings);
      }
      $strings[] = [$tokens, $branch];
    }
    if ($own === NULL || !$strings[$own][1]) {
      return [array_merge(...array_column($strings, 0)), []];
    }
    $list = $strings[$own][0];
    $alternatives = [];
    foreach ($strings as $index => $string) {
      if ($index === $own) {
        continue;
      }
      if ($string[1]) {
        $alternatives = array_merge($alternatives, $string[0]);
      }
      else {
        $list = array_merge($list, $string[0]);
      }
    }
    return [$list, $alternatives];
  }

  /**
   * Finds the array or argument list enclosing an offset.
   *
   * @return array{0: int, 1: int}|null
   *   The offsets of the opening and closing bracket, or NULL.
   */
  private function bracket(string $source, int $offset): ?array {
    $open = NULL;
    $depth = 0;
    for ($i = $offset - 1, $min = max(0, $offset - self::REACH); $i >= $min; $i--) {
      $char = $source[$i];
      if ($char === ']' || $char === ')') {
        $depth++;
      }
      elseif ($char === '[' || $char === '(') {
        if ($depth === 0) {
          $open = $i;
          break;
        }
        $depth--;
      }
    }
    if ($open === NULL) {
      return NULL;
    }
    $depth = 0;
    $max = min(strlen($source), $offset + self::REACH);
    for ($i = $offset; $i < $max; $i++) {
      $char = $source[$i];
      if ($char === '[' || $char === '(') {
        $depth++;
      }
      elseif ($char === ']' || $char === ')') {
        if ($depth === 0) {
          return [$open, $i];
        }
        $depth--;
      }
    }
    return NULL;
  }

  /**
   * Returns the variant prefix written before a utility (`md:hover:`).
   */
  private function variantBefore(string $source, int $offset): string {
    $start = $offset;
    while ($start > 0 && !preg_match('/[\s\'"`,;{}()]/', $source[$start - 1])) {
      $start--;
    }
    return $this->parse(substr($source, $start, $offset - $start) . 'x')[0];
  }

  /**
   * Splits a class token into its variant prefix and its utility.
   *
   * @return array{0: string, 1: string}
   *   The variant prefix (`md:hover:`, or ''), and the utility without `!`.
   */
  private function parse(string $token): array {
    $depth = 0;
    $split = -1;
    $length = strlen($token);
    for ($i = 0; $i < $length; $i++) {
      $char = $token[$i];
      if ($char === '[' || $char === '(') {
        $depth++;
      }
      elseif ($char === ']' || $char === ')') {
        $depth--;
      }
      elseif ($char === ':' && $depth === 0) {
        $split = $i;
      }
    }
    $variant = ltrim(substr($token, 0, $split + 1), '!');
    return [$variant, trim(substr($token, $split + 1), '!')];
  }

  /**
   * Classifies a `text-*` utility.
   *
   * @return string|null
   *   'size', 'color', or NULL for anything else (alignment, wrapping,
   *   another `text-base`, not a `text-*` utility).
   */
  private function kind(string $utility): ?string {
    if (!str_starts_with($utility, 'text-')) {
      return NULL;
    }
    $value = substr($utility, 5);
    if (!str_starts_with($value, '[') && !str_starts_with($value, '(')) {
      $value = explode('/', $value)[0];
    }
    if ($value === 'base') {
      return NULL;
    }
    if (preg_match('/^(xs|sm|lg|xl|[2-9]xl)$/', $value)) {
      return 'size';
    }
    $length = '/^(\[(length:|[\d.]+(px|r?em|%|vw|vh|ch|pt)\]|(calc|clamp|min|max)\()|\(length:)/';
    if (preg_match($length, $value)) {
      return 'size';
    }
    $other = '/^(left|center|right|justify|start|end|wrap|nowrap|balance|pretty|ellipsis|clip|shadow|opacity|indent)(-|$)/';
    if (preg_match($other, $value)) {
      return NULL;
    }
    return 'color';
  }

  /**
   * Splits a class list into tokens.
   *
   * @return string[]
   *   The tokens, stripped of quotes and punctuation around them.
   */
  private function split(string $text): array {
    $tokens = [];
    foreach (preg_split('/[\s,]+/', $text) as $token) {
      $token = trim($token, '\'"`;{}');
      if ($token !== '') {
        $tokens[] = $token;
      }
    }
    return $tokens;
  }

  /**
   * Whether the token at an offset is a known name that is not a color.
   */
  private function isNotColor(string $source, int $offset): bool {
    foreach (self::NOT_COLORS as $name) {
      if (substr($source, $offset, strlen($name)) === $name
        && !preg_match('/[\w-]/', $source[$offset + strlen($name)] ?? '')) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Whether color words sit within two lines of an offset.
   *
   * Keeps the literal `'base'` report to code about colors: a CSS library's
   * `base` group or a `$form['base']` key is not the palette.
   */
  private function nearColor(string $source, int $offset): bool {
    $lines = explode("\n", $source);
    $line = substr_count($source, "\n", 0, $offset);
    $start = max(0, $line - 2);
    $window = array_slice($lines, $start, $line - $start + 3);
    $words = '/pallet|palette|scheme|colou?r|(?<![\w-])(bg|text|border)-/i';
    return (bool) preg_match($words, implode("\n", $window));
  }

  /**
   * Returns the trimmed line around an offset, for the report.
   */
  private function line(string $source, int $offset): string {
    $start = strrpos(substr($source, 0, $offset), "\n");
    $start = $start === FALSE ? 0 : $start + 1;
    $end = $offset + strcspn($source, "\n", $offset);
    $line = trim(substr($source, $start, $end - $start));
    return mb_strlen($line) > 120 ? mb_substr($line, 0, 117) . '...' : $line;
  }

}
