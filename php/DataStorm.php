<?php
/**
 * LIB-DataStorm · PHP component renderer
 *
 * Tiny, dependency-free helpers that emit the same markup the CSS/JS expect.
 * All output is escaped. Options are merged over per-component defaults.
 *
 *   <?= DataStorm::button('Save', ['variant' => 'primary']) ?>
 *   <?= DataStorm::card('Body', ['title' => 'Hello']) ?>
 */
declare(strict_types=1);

final class DataStorm
{
    public const VERSION = '1.0.1';

    /** Base directory used to resolve asset URLs. */
    public static string $base = '';

    /* ------------------------------------------------------------------ util */

    /** HTML-escape a value. */
    public static function esc($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Build an attribute string from an associative array. */
    public static function attrs(array $attrs): string
    {
        $out = '';
        foreach ($attrs as $key => $value) {
            if ($value === null || $value === false || $value === '') {
                continue;
            }
            if ($value === true) {
                $out .= ' ' . self::esc($key);
                continue;
            }
            $out .= ' ' . self::esc($key) . '="' . self::esc($value) . '"';
        }
        return $out;
    }

    /** Merge caller options over defaults. */
    private static function opts(array $defaults, array $options): array
    {
        return array_merge($defaults, $options);
    }

    private static function classes(array $classes): string
    {
        return implode(' ', array_filter($classes, static fn ($c) => $c !== null && $c !== ''));
    }

    /* ---------------------------------------------------------------- assets */

    public static function css(string $href = 'dist/datastorm.css'): string
    {
        return '<link rel="stylesheet" href="' . self::esc(self::asset(self::$base . $href)) . '">';
    }

    public static function js(string $src = 'dist/datastorm.js'): string
    {
        return '<script src="' . self::esc(self::asset(self::$base . $src)) . '" defer></script>';
    }

    /** Append a cache-busting version query unless one is already present. */
    private static function asset(string $url): string
    {
        if (strpos($url, '?') !== false) {
            return $url;
        }
        return $url . '?v=' . self::VERSION;
    }

    /** Render a full <head> block (meta + title + assets + font preconnect). */
    public static function head(string $title = '', array $options = []): string
    {
        $o = self::opts([
            'css'      => 'dist/datastorm.css',
            'js'       => 'dist/datastorm.js',
            'theme'    => 'dark',
            'lang'     => 'en',
            'charset'  => 'UTF-8',
        ], $options);

        return '<meta charset="' . self::esc($o['charset']) . '">' . "\n"
            . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
            . '<script>(function(){var r=document.documentElement;if(r.hasAttribute("data-theme-lock"))return;try{var t=localStorage.getItem("ds-theme");if(t==="light"||t==="dark")r.setAttribute("data-theme",t);}catch(e){}})();</script>' . "\n"
            . ($title !== '' ? '<title>' . self::esc($title) . '</title>' . "\n" : '')
            . '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n"
            . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n"
            . self::css($o['css']) . "\n"
            . self::js($o['js']);
    }

    /* ------------------------------------------------------------------ icon */

    /**
     * Render an inline SVG icon referencing the sprite.
     * @param string $name  icon id without the "ds-i-" prefix, e.g. "check"
     */
    public static function icon(string $name, array $options = []): string
    {
        $o = self::opts([
            'size'  => 'default', // sm|default|lg|xl
            'class' => '',
            'label' => null,
            'attrs' => [],
        ], $options);

        $classes = ['ds-icon'];
        if ($o['size'] !== 'default') {
            $classes[] = 'ds-icon--' . $o['size'];
        }
        if ($o['class'] !== '') {
            $classes[] = $o['class'];
        }

        $a11y = $o['label'] !== null
            ? ['role' => 'img', 'aria-label' => $o['label']]
            : ['aria-hidden' => 'true'];

        return '<svg' . self::attrs(array_merge(['class' => self::classes($classes)], $a11y, $o['attrs']))
            . '><use href="#ds-i-' . self::esc($name) . '"></use></svg>';
    }

    /** Inline the icon sprite once per page (works without JavaScript). */
    public static function sprite(?string $path = null): string
    {
        $path = $path ?? __DIR__ . '/../src/icons/datastorm-icons.svg';
        if (!is_file($path)) {
            return '';
        }
        return '<div id="ds-icon-sprite" hidden aria-hidden="true" style="display:none">'
            . file_get_contents($path) . '</div>';
    }

    /* ---------------------------------------------------------------- charts */

    /**
     * Declarative chart container rendered by JS (DataStorm.chart).
     * @param string $type bar|hbar|line|area|donut|pie|sparkline|gauge
     * @param mixed  $data array/object of series or {labels,values}
     */
    public static function chart(string $type, $data, array $options = []): string
    {
        $o = self::opts(['class' => '', 'attrs' => [], 'label' => null], $options);

        $jsOpts = $options;
        unset($jsOpts['class'], $jsOpts['attrs'], $jsOpts['label']);

        $attrs = array_merge([
            'class'            => self::classes(['ds-chart', $o['class']]),
            'data-ds'          => 'chart',
            'data-chart-type'  => $type,
            'data-chart'       => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ], $o['attrs']);

        if (!empty($jsOpts)) {
            $attrs['data-chart-options'] = json_encode($jsOpts, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        if ($o['label'] !== null) {
            $attrs['role'] = 'img';
            $attrs['aria-label'] = $o['label'];
        }
        return '<div' . self::attrs($attrs) . '></div>';
    }

    /** KPI / stat card. */
    public static function stat(string $value, array $options = []): string
    {
        $o = self::opts([
            'label'      => null,
            'delta'      => null, // e.g. "+12.5%"
            'trend'      => null, // up|down|flat
            'icon'       => null, // icon name
            'spark'      => null, // array of numbers -> sparkline
            'sparkColor' => null,
            'class'      => '',
            'attrs'      => [],
        ], $options);

        $icon = $o['icon'] !== null
            ? '<span class="ds-stat__icon">' . self::icon($o['icon'], ['size' => 'lg']) . '</span>'
            : '';
        $delta = $o['delta'] !== null
            ? '<span class="ds-stat__trend' . ($o['trend'] ? ' ds-stat__trend--' . $o['trend'] : '') . '">'
                . self::esc($o['delta']) . '</span>'
            : '';
        $spark = $o['spark'] !== null
            ? '<div class="ds-stat__spark">' . self::chart('sparkline', $o['spark'], [
                'color'  => $o['sparkColor'],
                'height' => 44,
                'area'   => true,
              ]) . '</div>'
            : '';

        $html = '<div' . self::attrs(array_merge(['class' => self::classes(['ds-stat', $o['class']])], $o['attrs'])) . '>';
        $html .= '<div class="ds-stat__top"><span class="ds-stat__label">' . self::esc($o['label']) . '</span>' . $icon . '</div>';
        $html .= '<div class="ds-stat__value">' . self::esc($value) . '</div>';
        if ($delta !== '' || $spark !== '') {
            $html .= '<div class="ds-stat__row">' . $delta . $spark . '</div>';
        }
        return $html . '</div>';
    }

    /** Legend for charts. @param array<array{label:string,color?:string}> $items */
    public static function legend(array $items): string
    {
        $html = '<div class="ds-legend">';
        foreach (array_values($items) as $i => $item) {
            $label = is_array($item) ? ($item['label'] ?? '') : $item;
            $color = is_array($item) && isset($item['color'])
                ? $item['color']
                : 'var(--ds-chart-' . (($i % 8) + 1) . ')';
            $html .= '<span class="ds-legend__item"><span class="ds-legend__swatch" style="background:'
                . self::esc($color) . '"></span>' . self::esc($label) . '</span>';
        }
        return $html . '</div>';
    }

    /** Card wrapper around a chart. */
    public static function chartCard(string $title, string $chartHtml, array $options = []): string
    {
        $o = self::opts(['desc' => null, 'actions' => null, 'class' => '', 'attrs' => []], $options);
        // The actions are one box, not a run of loose children: the head is a
        // space-between row, and as loose children each button was spaced out on
        // its own and moved about whenever a neighbour appeared or wrapped. In
        // one wrapper they stay together and wrap as a unit.
        $head = '<div class="ds-chart-card__head"><div class="ds-chart-card__text"><div class="ds-chart-card__title">' . self::esc($title) . '</div>'
            . ($o['desc'] !== null ? '<div class="ds-chart-card__desc">' . self::esc($o['desc']) . '</div>' : '')
            . '</div>'
            . ($o['actions'] !== null ? '<div class="ds-chart-card__actions">' . $o['actions'] . '</div>' : '')
            . '</div>';
        return '<div' . self::attrs(array_merge(['class' => self::classes(['ds-card', 'ds-chart-card', $o['class']])], $o['attrs'])) . '>'
            . $head . $chartHtml . '</div>';
    }

    /* ---------------------------------------------------------------- sheet */

    /**
     * Excel-like editable sheet with a formula engine.
     * @param array $data 2D array of raw cell strings (formulas start with "=")
     */
    public static function sheet(array $data, array $options = []): string
    {
        $o = self::opts([
            'class'    => '',
            'attrs'    => [],
            'cols'     => null,
            'rows'     => null,
            'mode'     => null,     // read|write (default: write, or read when readOnly)
            'readOnly' => false,    // shorthand for mode "read"
            'formulas' => [],
            // How a cell imported from a workbook maps onto this grid, so its
            // formula can be recomputed here: ['rowShift' => int, 'cols' => map].
            'rebase'   => null,
            // Cells of the worksheets those formulas read from, so refs to
            // another sheet can be evaluated here: ['Sheet name' => ['A1' => v]].
            'external' => null,
            // Show the row of "Add row" / "Add column" buttons under the grid
            // (structure editing; only useful in "write").
            'grow'     => false,
            // Keep the first body row (the imported header row) in view while
            // the table scrolls. Off by default: only worth it on tall tables.
            'freezeHeader' => false,
            'label'    => null,
        ], $options);

        $config = ['data' => $data];
        if ($o['cols'] !== null) {
            $config['cols'] = (int) $o['cols'];
        }
        if ($o['rows'] !== null) {
            $config['rows'] = (int) $o['rows'];
        }
        if ($o['mode'] === 'read' || $o['mode'] === 'write') {
            $config['mode'] = $o['mode'];
        } elseif ($o['readOnly']) {
            $config['readOnly'] = true;
        }
        if (!empty($o['formulas'])) {
            $config['formulas'] = $o['formulas'];
        }
        if (is_array($o['rebase'])) {
            $config['rebase'] = $o['rebase'];
        }
        if (is_array($o['external']) && $o['external']) {
            $config['external'] = $o['external'];
        }
        if (!empty($o['grow'])) {
            $config['grow'] = true;
        }
        if (!empty($o['freezeHeader'])) {
            $config['freezeHeader'] = true;
        }

        $attrs = array_merge([
            'class'      => self::classes(['ds-sheet', $o['class']]),
            'data-ds'    => 'sheet',
            'data-sheet' => json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ], $o['attrs']);

        if ($o['label'] !== null) {
            $attrs['aria-label'] = $o['label'];
        }
        return '<div' . self::attrs($attrs) . '></div>';
    }

    /* --------------------------------------------------------------- button */

    public static function button(string $label, array $options = []): string
    {
        $o = self::opts([
            'variant'   => 'default', // default|primary|secondary|outline|ghost|destructive|success|link
            'size'      => 'default', // sm|default|lg|icon
            'type'      => 'button',
            'href'      => null,
            'icon'      => null,
            'iconAfter' => null,
            'block'     => false,
            'disabled'  => false,
            'class'     => '',
            'attrs'     => [],
        ], $options);

        $classes = ['ds-btn'];
        if ($o['variant'] !== 'default') {
            $classes[] = 'ds-btn--' . $o['variant'];
        }
        if ($o['size'] !== 'default') {
            $classes[] = 'ds-btn--' . $o['size'];
        }
        if ($o['block']) {
            $classes[] = 'ds-btn--block';
        }
        if ($o['class'] !== '') {
            $classes[] = $o['class'];
        }

        $icon = $o['icon'] !== null ? '<span aria-hidden="true">' . $o['icon'] . '</span>' : '';
        $iconAfter = $o['iconAfter'] !== null ? '<span aria-hidden="true">' . $o['iconAfter'] . '</span>' : '';
        $inner = $icon . ($label !== '' ? '<span>' . self::esc($label) . '</span>' : '') . $iconAfter;

        if ($o['href'] !== null) {
            $attrs = ['class' => self::classes($classes), 'href' => $o['href']];
            if ($o['disabled']) {
                $attrs['aria-disabled'] = 'true';
                $attrs['tabindex'] = '-1';
                $classes[] = 'is-disabled';
                $attrs['class'] = self::classes($classes);
            }
            return '<a' . self::attrs(array_merge($attrs, $o['attrs'])) . '>' . $inner . '</a>';
        }

        $attrs = [
            'type'  => $o['type'],
            'class' => self::classes($classes),
        ];
        if ($o['disabled']) {
            $attrs['disabled'] = true;
        }
        return '<button' . self::attrs(array_merge($attrs, $o['attrs'])) . '>' . $inner . '</button>';
    }

    /* ---------------------------------------------------------------- badge */

    public static function badge(string $label, array $options = []): string
    {
        $o = self::opts([
            'variant' => 'default', // default|primary|success|warning|destructive|info|soft|outline
            'class'   => '',
            'attrs'   => [],
        ], $options);

        $classes = ['ds-badge'];
        if ($o['variant'] !== 'default') {
            $classes[] = 'ds-badge--' . $o['variant'];
        }
        if ($o['class'] !== '') {
            $classes[] = $o['class'];
        }
        return '<span' . self::attrs(array_merge(['class' => self::classes($classes)], $o['attrs'])) . '>'
            . self::esc($label) . '</span>';
    }

    /* ----------------------------------------------------------------- card */

    /** $content is raw HTML (already safe) or plain text — caller decides. */
    public static function card(string $content, array $options = []): string
    {
        $o = self::opts([
            'title'       => null,
            'description' => null,
            'footer'      => null,
            'elevated'    => false,
            'interactive' => false,
            'class'       => '',
            'attrs'       => [],
        ], $options);

        $classes = ['ds-card'];
        if ($o['elevated']) {
            $classes[] = 'ds-card--elevated';
        }
        if ($o['interactive']) {
            $classes[] = 'ds-card--interactive';
        }
        if ($o['class'] !== '') {
            $classes[] = $o['class'];
        }

        $html = '<div' . self::attrs(array_merge(['class' => self::classes($classes)], $o['attrs'])) . '>';

        if ($o['title'] !== null || $o['description'] !== null) {
            $html .= '<div class="ds-card__header">';
            if ($o['title'] !== null) {
                $html .= '<div class="ds-card__title">' . self::esc($o['title']) . '</div>';
            }
            if ($o['description'] !== null) {
                $html .= '<div class="ds-card__description">' . self::esc($o['description']) . '</div>';
            }
            $html .= '</div>';
        }

        $html .= '<div class="ds-card__content">' . $content . '</div>';

        if ($o['footer'] !== null) {
            $html .= '<div class="ds-card__footer">' . $o['footer'] . '</div>';
        }

        return $html . '</div>';
    }

    /* ---------------------------------------------------------------- alert */

    public static function alert(string $body, array $options = []): string
    {
        $o = self::opts([
            'variant' => 'default', // default|success|warning|info|destructive
            'title'   => null,
            'icon'    => null,
            'class'   => '',
            'attrs'   => [],
        ], $options);

        $classes = ['ds-alert'];
        if ($o['variant'] !== 'default') {
            $classes[] = 'ds-alert--' . $o['variant'];
        }
        if ($o['class'] !== '') {
            $classes[] = $o['class'];
        }

        $html = '<div role="alert"' . self::attrs(array_merge(['class' => self::classes($classes)], $o['attrs'])) . '>';
        if ($o['icon'] !== null) {
            $html .= '<span class="ds-alert__icon" aria-hidden="true">' . $o['icon'] . '</span>';
        }
        $html .= '<div>';
        if ($o['title'] !== null) {
            $html .= '<div class="ds-alert__title">' . self::esc($o['title']) . '</div>';
        }
        $html .= '<div class="ds-alert__body">' . $body . '</div></div></div>';
        return $html;
    }

    /* ---------------------------------------------------------------- input */

    public static function input(array $options = []): string
    {
        $o = self::opts([
            'name'        => null,
            'type'        => 'text',
            'value'       => null,
            'placeholder' => null,
            'id'          => null,
            'label'       => null,
            'hint'        => null,
            'error'       => null,
            'class'       => '',
            'attrs'       => [],
        ], $options);

        $id = $o['id'] ?? ($o['name'] !== null ? 'ds-' . $o['name'] : null);

        $field = '<input' . self::attrs(array_merge([
            'type'        => $o['type'],
            'id'          => $id,
            'name'        => $o['name'],
            'value'       => $o['value'],
            'placeholder' => $o['placeholder'],
            'class'       => self::classes(['ds-input', $o['class']]),
            'aria-invalid' => $o['error'] !== null ? 'true' : null,
        ], $o['attrs'])) . '>';

        if ($o['label'] === null && $o['hint'] === null && $o['error'] === null) {
            return $field;
        }

        $html = '<div class="ds-field">';
        if ($o['label'] !== null) {
            $html .= '<label class="ds-label"' . ($id ? ' for="' . self::esc($id) . '"' : '') . '>' . self::esc($o['label']) . '</label>';
        }
        $html .= $field;
        if ($o['error'] !== null) {
            $html .= '<span class="ds-error-text">' . self::esc($o['error']) . '</span>';
        } elseif ($o['hint'] !== null) {
            $html .= '<span class="ds-hint">' . self::esc($o['hint']) . '</span>';
        }
        return $html . '</div>';
    }

    public static function textarea(array $options = []): string
    {
        $o = self::opts([
            'name'        => null,
            'value'       => '',
            'placeholder' => null,
            'id'          => null,
            'rows'        => 4,
            'label'       => null,
            'class'       => '',
            'attrs'       => [],
        ], $options);

        $id = $o['id'] ?? ($o['name'] !== null ? 'ds-' . $o['name'] : null);
        $field = '<textarea' . self::attrs(array_merge([
            'id'          => $id,
            'name'        => $o['name'],
            'rows'        => $o['rows'],
            'placeholder' => $o['placeholder'],
            'class'       => self::classes(['ds-textarea', $o['class']]),
        ], $o['attrs'])) . '>' . self::esc($o['value']) . '</textarea>';

        if ($o['label'] === null) {
            return $field;
        }
        return '<div class="ds-field"><label class="ds-label"' . ($id ? ' for="' . self::esc($id) . '"' : '')
            . '>' . self::esc($o['label']) . '</label>' . $field . '</div>';
    }

    /** @param array<string,string> $options value => label */
    public static function select(array $options, array $settings = []): string
    {
        $o = self::opts([
            'name'    => null,
            'id'      => null,
            'value'   => null,
            'label'   => null,
            'class'   => '',
            'attrs'   => [],
        ], $settings);

        $id = $o['id'] ?? ($o['name'] !== null ? 'ds-' . $o['name'] : null);

        $html = '<select' . self::attrs(array_merge([
            'id'    => $id,
            'name'  => $o['name'],
            'class' => self::classes(['ds-select', $o['class']]),
        ], $o['attrs'])) . '>';
        foreach ($options as $value => $label) {
            $selected = (string) $o['value'] === (string) $value ? ' selected' : '';
            $html .= '<option value="' . self::esc($value) . '"' . $selected . '>' . self::esc($label) . '</option>';
        }
        $html .= '</select>';

        if ($o['label'] === null) {
            return $html;
        }
        return '<div class="ds-field"><label class="ds-label"' . ($id ? ' for="' . self::esc($id) . '"' : '')
            . '>' . self::esc($o['label']) . '</label>' . $html . '</div>';
    }

    /* -------------------------------------------------------------- progress */

    public static function progress(int $value, array $options = []): string
    {
        $o = self::opts([
            'variant' => 'default', // default|success|warning|destructive
            'showLabel' => false,
            'class'   => '',
            'attrs'   => [],
        ], $options);

        $value = max(0, min(100, $value));
        $classes = ['ds-progress'];
        if ($o['variant'] !== 'default') {
            $classes[] = 'ds-progress--' . $o['variant'];
        }
        if ($o['class'] !== '') {
            $classes[] = $o['class'];
        }
        $bar = '<div class="ds-progress__bar" style="width:' . $value . '%"></div>';
        $html = '<div' . self::attrs(array_merge([
            'class'         => self::classes($classes),
            'role'          => 'progressbar',
            'aria-valuemin' => '0',
            'aria-valuemax' => '100',
            'aria-valuenow' => (string) $value,
        ], $o['attrs'])) . '>' . $bar . '</div>';

        if ($o['showLabel']) {
            $html .= '<div class="ds-hint ds-mt-1">' . $value . '%</div>';
        }
        return $html;
    }

    /* ---------------------------------------------------------------- avatar */

    public static function avatar(string $name, array $options = []): string
    {
        $o = self::opts([
            'src'   => null,
            'size'  => 'default', // sm|default|lg
            'square' => false,
            'class' => '',
            'attrs' => [],
        ], $options);

        $classes = ['ds-avatar'];
        if ($o['size'] !== 'default') {
            $classes[] = 'ds-avatar--' . $o['size'];
        }
        if ($o['square']) {
            $classes[] = 'ds-avatar--square';
        }
        if ($o['class'] !== '') {
            $classes[] = $o['class'];
        }

        $trimmed = trim($name);
        $initial = self::esc(
            function_exists('mb_substr')
                ? mb_strtoupper(mb_substr($trimmed, 0, 1, 'UTF-8'), 'UTF-8')
                : strtoupper(substr($trimmed, 0, 1))
        );
        $inner = $o['src'] !== null
            ? '<img src="' . self::esc($o['src']) . '" alt="' . self::esc($name) . '">'
            : $initial;

        return '<span' . self::attrs(array_merge([
            'class' => self::classes($classes),
            'title' => $name,
        ], $o['attrs'])) . '>' . $inner . '</span>';
    }

    /* ---------------------------------------------------------------- dialog */

    public static function dialog(string $id, string $body, array $options = []): string
    {
        $o = self::opts([
            'title'       => null,
            'description' => null,
            'footer'      => null,
            'class'       => '',
        ], $options);

        $classes = self::classes(['ds-dialog', $o['class']]);
        $html = '<div class="' . $classes . '" id="' . self::esc($id) . '" data-ds="dialog" role="dialog" aria-modal="true" aria-labelledby="' . self::esc($id) . '-title">';
        $html .= '<div class="ds-dialog__backdrop" data-ds-close></div>';
        $html .= '<div class="ds-dialog__panel">';
        $html .= '<button class="ds-dialog__close" type="button" data-ds-close aria-label="Close">'
            . self::icon('x', ['size' => 'lg']) . '</button>';
        if ($o['title'] !== null || $o['description'] !== null) {
            $html .= '<div class="ds-dialog__header">';
            if ($o['title'] !== null) {
                $html .= '<div class="ds-dialog__title" id="' . self::esc($id) . '-title">' . self::esc($o['title']) . '</div>';
            }
            if ($o['description'] !== null) {
                $html .= '<div class="ds-dialog__description">' . self::esc($o['description']) . '</div>';
            }
            $html .= '</div>';
        }
        $html .= $body;
        if ($o['footer'] !== null) {
            $html .= '<div class="ds-dialog__footer">' . $o['footer'] . '</div>';
        }
        return $html . '</div></div>';
    }

    /* ----------------------------------------------------------------- toast */

    /** Fire a toast on load — handy for PHP flash messages. */
    public static function toast(string $message, string $variant = 'default', array $options = []): string
    {
        $payload = array_merge(['variant' => $variant], $options);
        return '<script>document.addEventListener("DOMContentLoaded",function(){'
            . 'if(window.DataStorm)DataStorm.toast(' . json_encode($message) . ',' . json_encode($payload) . ');'
            . '});</script>';
    }
}
