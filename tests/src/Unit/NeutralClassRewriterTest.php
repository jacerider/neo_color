<?php

declare(strict_types=1);

namespace Drupal\Tests\neo_color\Unit;

use Drupal\neo_color\NeutralClassRewriter;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The codemod's rewriting of `base` color utilities to `neutral`.
 *
 * @see \Drupal\neo_color\NeutralClassRewriter
 */
#[Group('neo_color')]
final class NeutralClassRewriterTest extends UnitTestCase {

  /**
   * The rewriter.
   */
  private NeutralClassRewriter $rewriter;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->rewriter = new NeutralClassRewriter();
  }

  /**
   * Every palette utility form is rewritten.
   */
  #[DataProvider('providerUtilities')]
  public function testUtilities(string $before, string $after): void {
    $result = $this->rewriter->rewrite("<div class=\"$before\">", 'twig');
    $this->assertSame("<div class=\"$after\">", $result['contents']);
    $this->assertSame(
      [NeutralClassRewriter::CHANGED],
      array_unique(array_column($result['rows'], 'status')),
    );
  }

  /**
   * Utility forms, before and after.
   */
  public static function providerUtilities(): array {
    return [
      'shade' => ['bg-base-100', 'bg-neutral-100'],
      'zero shade' => ['bg-base-0', 'bg-neutral-0'],
      'shade content' => ['text-base-500-content', 'text-neutral-500-content'],
      'content' => ['bg-base-content', 'bg-neutral-content'],
      'hover' => ['bg-base-hover', 'bg-neutral-hover'],
      'hover content' => [
        'text-base-hover-content',
        'text-neutral-hover-content',
      ],
      'fixed' => ['text-base-fixed-500', 'text-neutral-fixed-500'],
      'opacity' => ['text-base-500/50', 'text-neutral-500/50'],
      'arbitrary opacity' => ['bg-base-100/[0.3]', 'bg-neutral-100/[0.3]'],
      'variants' => [
        'md:hover:border-t-base-200',
        'md:hover:border-t-neutral-200',
      ],
      'arbitrary variant' => [
        '[&_strong]:text-base-900 data-[open]:bg-base-50',
        '[&_strong]:text-neutral-900 data-[open]:bg-neutral-50',
      ],
      'important prefix' => ['!bg-base-0', '!bg-neutral-0'],
      'important suffix' => ['bg-base-0!', 'bg-neutral-0!'],
      'bare bg' => ['bg-base', 'bg-neutral'],
      'bare border opacity' => ['border-base/50', 'border-neutral/50'],
      'text opacity is the color' => ['text-base/50', 'text-neutral/50'],
      'ring offset' => ['ring-offset-base-50', 'ring-offset-neutral-50'],
      'inset ring' => ['inset-ring-base-100', 'inset-ring-neutral-100'],
      'gradient' => [
        'from-base-0 via-base-100 to-base-950',
        'from-neutral-0 via-neutral-100 to-neutral-950',
      ],
      'divide' => ['divide-base-200', 'divide-neutral-200'],
      'placeholder' => [
        'placeholder-base-400 placeholder:text-base-400',
        'placeholder-neutral-400 placeholder:text-neutral-400',
      ],
      'buttons' => [
        'btn btn-base btn-outline-base btn-text-base lg:btn-lg',
        'btn btn-neutral btn-outline-neutral btn-text-neutral lg:btn-lg',
      ],
      'form item color utilities' => [
        'form-item-base-base-0 form-item-border-base-300 form-item-base-primary',
        'form-item-neutral-neutral-0 form-item-border-neutral-300 '
        . 'form-item-neutral-primary',
      ],
      'form item family' => [
        'bg-form-item-base hover:bg-form-item-base-50 border-form-item-base-200',
        'bg-form-item-neutral hover:bg-form-item-neutral-50 '
        . 'border-form-item-neutral-200',
      ],
      'misc prefixes' => [
        'fill-base-500 stroke-base-500 outline-base-300 decoration-base-400 '
        . 'shadow-base-900 caret-base-700 accent-base-500',
        'fill-neutral-500 stroke-neutral-500 outline-neutral-300 '
        . 'decoration-neutral-400 shadow-neutral-900 caret-neutral-700 '
        . 'accent-neutral-500',
      ],
    ];
  }

  /**
   * CSS variables are rewritten; lookalikes are not.
   */
  public function testCssVariables(): void {
    $css = <<<'CSS'
      .a { color: rgb(var(--color-base-500) / 0.5); }
      .b { --color-base: 1 2 3; background: var(--color-base-0-content); }
      .c { --color-baseline: 1; }
      CSS;
    $result = $this->rewriter->rewrite($css, 'css');
    $this->assertSame(<<<'CSS'
      .a { color: rgb(var(--color-neutral-500) / 0.5); }
      .b { --color-neutral: 1 2 3; background: var(--color-neutral-0-content); }
      .c { --color-baseline: 1; }
      CSS, $result['contents']);
    $this->assertCount(3, $result['rows']);
  }

  /**
   * The form field color variables of neo_base follow the family rename.
   */
  public function testFormItemVariables(): void {
    $css = <<<'CSS'
      :root { --form-item-base: rgb(var(--color-base-0)); }
      .a { --color-form-item-base-invalid: var(--form-item-base-invalid); }
      .b { --form-item-baseline: 1; }
      CSS;
    $result = $this->rewriter->rewrite($css, 'css');
    $this->assertSame(<<<'CSS'
      :root { --form-item-neutral: rgb(var(--color-neutral-0)); }
      .a { --color-form-item-neutral-invalid: var(--form-item-neutral-invalid); }
      .b { --form-item-baseline: 1; }
      CSS, $result['contents']);
    $this->assertSame(
      'form-item-base → form-item-neutral',
      $result['rows'][0]['change'],
    );
    $this->assertSame(
      ['bg-form-item-base-50'],
      $this->rewriter->find('p-2 bg-form-item-base-50'),
    );
  }

  /**
   * An `@apply` line follows the same rules, judged on that line.
   */
  public function testApply(): void {
    $css = <<<'CSS'
      .a { @apply bg-base-100 text-base text-xs; }
      .b { @apply p-3 text-base hover:text-primary; }
      .c { @apply text-base text-primary-content; }
      CSS;
    $result = $this->rewriter->rewrite($css, 'css');
    $this->assertSame(<<<'CSS'
      .a { @apply bg-neutral-100 text-neutral text-xs; }
      .b { @apply p-3 text-neutral hover:text-primary; }
      .c { @apply text-base text-primary-content; }
      CSS, $result['contents']);
  }

  /**
   * A bare `text-base` is judged by the class list it belongs to.
   */
  #[DataProvider('providerTextBase')]
  public function testTextBase(string $source, string $extension, string $status): void {
    $result = $this->rewriter->rewrite($source, $extension);
    $rows = array_values(array_filter(
      $result['rows'],
      fn ($row) => str_starts_with($row['change'], 'text-base '),
    ));
    $this->assertCount(1, $rows);
    $this->assertSame($status, $rows[0]['status']);
    $expected = $status === NeutralClassRewriter::KEPT
      ? $source
      : preg_replace('/(?<![\w-])text-base(?![\w-])/', 'text-neutral', $source);
    $this->assertSame($expected, $result['contents']);
  }

  /**
   * Class lists around a bare `text-base`, and the verdict.
   */
  public static function providerTextBase(): array {
    $changed = NeutralClassRewriter::CHANGED;
    $kept = NeutralClassRewriter::KEPT;
    $review = NeutralClassRewriter::REVIEW;
    return [
      'size beside: the color' => [
        '<span class="text-lg text-base mr-1">',
        'twig',
        $changed,
      ],
      'color beside: the size' => [
        '<p class="mt-2 text-base text-default/70">',
        'twig',
        $kept,
      ],
      'neither' => ['<label class="flex text-base">', 'twig', $review],
      'both' => [
        '<p class="text-base text-lg text-primary">',
        'twig',
        $review,
      ],
      'responsive size ramp' => [
        '<p class="text-sm md:text-base">',
        'twig',
        $kept,
      ],
      'hover color only' => [
        '<a class="p-3 text-base hover:text-primary">',
        'twig',
        $changed,
      ],
      'same-variant evidence wins' => [
        '<a class="text-base text-default hover:text-primary md:text-lg">',
        'twig',
        $kept,
      ],
      'multi-line twig array, size' => [
        "{%\n  set classes = [\n    'flex',\n    'text-base',\n"
        . "    'text-xs',\n  ]\n%}",
        'twig',
        $changed,
      ],
      'multi-line twig array, color' => [
        "{%\n  set classes = [\n    'text-base',\n"
        . "    is_active ? 'text-default font-bold',\n  ]\n%}",
        'twig',
        $kept,
      ],
      'twig ternary in an attribute' => [
        '<p class="p-4 {{ big ? \'text-base\' }} text-lg">',
        'twig',
        $changed,
      ],
      'php array' => [
        "\$build['#attributes']['class'] = [\n  'text-base',\n"
        . "  'text-sm',\n];",
        'php',
        $changed,
      ],
      'php string holding html' => [
        "'#prefix' => '<div class=\"flex text-base text-primary\">',",
        'php',
        $kept,
      ],
      'classList.add' => [
        "el.classList.add('flex', 'text-base', 'text-xs');",
        'ts',
        $changed,
      ],
      'twig string' => [
        "{% set summary = 'text-base relative hover:text-primary-500' %}",
        'twig',
        $changed,
      ],
      'ternary size ladder' => [
        "{% set c = [\n  'leading-tight',\n  size == 'lg' ? 'font-bold text-lg',\n"
        . "  size == 'md' ? 'font-bold text-base',\n"
        . "  size == 'sm' ? 'font-semibold text-sm',\n] %}",
        'twig',
        $kept,
      ],
      'ternary color alternative' => [
        "{% set c = [\n  is_default ? 'text-black',\n"
        . "  not is_default ? 'text-base',\n] %}",
        'twig',
        $changed,
      ],
      'ternary with an unconditional size' => [
        "{% set c = ['text-sm', big ? 'text-base'] %}",
        'twig',
        $changed,
      ],
      'unconditional token, conditional size' => [
        "{% set c = ['flex', 'text-base', big ? 'text-xl'] %}",
        'twig',
        $changed,
      ],
      'arbitrary size beside' => [
        '<p class="text-[0.62rem] text-base">',
        'twig',
        $changed,
      ],
      'alignment is no evidence' => [
        '<p class="text-center text-base">',
        'twig',
        $review,
      ],
    ];
  }

  /**
   * A string that is exactly a shade value is a stored color.
   */
  public function testShadeValues(): void {
    $yaml = "color: base-900\nink: 'base-0-content'\nlist:\n  - base-50\n"
      . "size: base-1000\nclass: base-line\nbare: base-content\n"
      . "hover: 'base-hover-content'\n";
    $this->assertSame(
      "color: neutral-900\nink: 'neutral-0-content'\nlist:\n  - neutral-50\n"
      . "size: base-1000\nclass: base-line\nbare: neutral-content\n"
      . "hover: 'neutral-hover-content'\n",
      $this->rewriter->rewrite($yaml, 'yml')['contents'],
    );

    $twig = "{{ swatch('base-500') }} color: base-900";
    $this->assertSame(
      "{{ swatch('neutral-500') }} color: base-900",
      $this->rewriter->rewrite($twig, 'twig')['contents'],
      'Unquoted values are only YAML scalars in YAML files.',
    );
  }

  /**
   * Class names assembled in code are reported, never rewritten.
   */
  #[DataProvider('providerReported')]
  public function testReported(string $source, string $extension, string $why): void {
    $result = $this->rewriter->rewrite($source, $extension);
    $this->assertSame($source, $result['contents']);
    $this->assertNotEmpty($result['rows']);
    foreach ($result['rows'] as $row) {
      $this->assertSame(NeutralClassRewriter::MANUAL, $row['status']);
    }
    $this->assertStringContainsString($why, $result['rows'][0]['note']);
  }

  /**
   * Sources the codemod cannot decide.
   */
  public static function providerReported(): array {
    $assembled = 'assembled in code';
    return [
      'twig concat' => ["{{ 'bg-' ~ role }}", 'twig', $assembled],
      'twig interpolation' => ['<p class="bg-{{ role }}-500">', 'twig', $assembled],
      'php interpolation' => ['$c = "text-{$role}";', 'php', $assembled],
      'php variable' => ['$c = "border-$role";', 'php', $assembled],
      'php concat' => ["\$c = 'text-' . \$x;", 'php', $assembled],
      'template literal' => ['`bg-${kind}-500`', 'ts', $assembled],
      'js concat' => ["'fill-' + kind", 'js', $assembled],
      'unknown suffix' => ['<p class="bg-base-line">', 'twig', 'does not recognize'],
      'dynamic shade' => [
        '<p class="bg-base-{{ shade }}">',
        'twig',
        'does not recognize',
      ],
      'unknown shade' => ['<p class="text-base-1000">', 'twig', 'does not recognize'],
      'literal base' => [
        "\$pallet = \$scheme->get('base');",
        'php',
        'Literal `base`',
      ],
      'literal base near a utility' => [
        "{% set c = [\n  color == 'base' ? 'p-2',\n  'bg-primary',\n] %}",
        'twig',
        'Literal `base`',
      ],
    ];
  }

  /**
   * Words that only look like the utilities are left alone, unreported.
   */
  public function testLookalikes(): void {
    $source = <<<'TWIG'
      A text-based search in the neo-base theme, items-baseline,
      .btn-based, base_theme, bg-baseline, my-bg-base-100, $text-base_x,
      --color-baseline, rebase-500, "base-ish", database.
      TWIG;
    $result = $this->rewriter->rewrite($source, 'twig');
    $this->assertSame($source, $result['contents']);
    $this->assertSame([], $result['rows']);
  }

  /**
   * A known name that only looks like a `base` color is not reported.
   */
  public function testKnownNonColorNames(): void {
    $css = ".btn-text { @apply btn-base-text; }\n.x { @apply btn-base-texture; }";
    $rows = $this->rewriter->rewrite($css, 'css')['rows'];
    $this->assertCount(1, $rows, 'btn-base-text is skipped; a lookalike is not.');
    $this->assertSame(2, $rows[0]['line']);
  }

  /**
   * Rows say which are leftovers 2.0 no longer generates.
   */
  public function testLeftoverFlag(): void {
    $source = "<p class=\"bg-base-100 flex text-base\">{{ 'bg-' ~ role }}";
    $rows = $this->rewriter->rewrite($source, 'twig')['rows'];
    $flags = array_combine(array_column($rows, 'change'), array_column($rows, 'leftover'));
    $this->assertTrue($flags['bg-base-100 → bg-neutral-100']);
    $this->assertFalse($flags['text-base → text-neutral'], 'Bare text-base is valid in 2.0.');
    $this->assertCount(3, $rows);
    $this->assertFalse($rows[2]['leftover'], 'A code heuristic is not a leftover.');
  }

  /**
   * A literal `'base'` is only worth reporting in code about colors.
   */
  public function testLiteralBaseOnlyInColorCode(): void {
    foreach (['yml', 'css', 'md'] as $extension) {
      $result = $this->rewriter->rewrite("pallet: 'base'", $extension);
      $this->assertSame([], $result['rows'], $extension);
    }
    $php = "\$libraries['x']['css']['base'] = [];\n\n\n\n\$color = 1;";
    $this->assertSame([], $this->rewriter->rewrite($php, 'php')['rows']);
  }

  /**
   * Rows carry the line they are on, in file order.
   */
  public function testRowsCarryLines(): void {
    $source = "<p class=\"bg-base-0\">\n\n<p class=\"p-2\n  border-base-200\">";
    $rows = $this->rewriter->rewrite($source, 'twig')['rows'];
    $this->assertSame([1, 4], array_column($rows, 'line'));
    $this->assertSame('bg-base-0 → bg-neutral-0', $rows[0]['change']);
  }

  /**
   * A second run changes nothing.
   */
  public function testIdempotent(): void {
    $source = <<<'TWIG'
      {% set classes = [
        'text-base',
        'text-xs',
        'bg-base-100',
      ] %}
      <p class="text-base text-default/70 border-base-200/50">
      <p class="flex text-base hover:bg-base-hover">
      <style>.x { @apply text-base-500 text-base text-sm; color: var(--color-base-500); }</style>
      {{ swatch('base-500') }}
      TWIG;
    $first = $this->rewriter->rewrite($source, 'twig');
    $this->assertNotSame($source, $first['contents']);

    $second = $this->rewriter->rewrite($first['contents'], 'twig');
    $this->assertSame($first['contents'], $second['contents']);
    $statuses = array_unique(array_column($second['rows'], 'status'));
    $this->assertSame([NeutralClassRewriter::KEPT], array_values($statuses));
  }

  /**
   * Finding tokens in a stored value, for the config and content report.
   */
  public function testFind(): void {
    $this->assertSame(
      ['bg-base-100', '--color-base-500'],
      $this->rewriter->find('p-4 bg-base-100 text-base var(--color-base-500)'),
      'Bare text-base is the 1rem size in 2.0, not a leftover.',
    );
    $this->assertSame(['base-900'], $this->rewriter->find('base-900'));
    $this->assertSame([], $this->rewriter->find('a text-based base-line'));
  }

}
