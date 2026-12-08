<?php

/**
 * Dharma MCP — набор «Слайдер».
 *
 * @package    plg_dharmamcp_slider
 * @copyright  (C) 2026 Dharma. Все права защищены.
 * @license    GNU General Public License версии 2 или новее; см. LICENSE.txt
 */

declare(strict_types=1);

namespace Dharma\Plugin\DharmaMcp\Slider\Tool;

\defined('_JEXEC') or die;

use Dharma\Component\DharmaMcp\Site\Tool\AbstractTool;
use Dharma\Component\DharmaMcp\Site\Tool\ToolContext;
use Dharma\Component\DharmaMcp\Site\Tool\ToolException;
use Dharma\Plugin\DharmaMcp\Slider\Support\SliderHelper;

/**
 * Общая база для инструментов управления модулем `mod_dharma_slider`: права ACL, JSON Schema полей слайда и превью.
 */
abstract class AbstractSliderTool extends AbstractTool
{
    public function getPack(): string
    {
        return 'slider';
    }

    protected static function requireAvailable(ToolContext $context): void
    {
        if (!SliderHelper::isModuleAvailable($context->db)) {
            throw ToolException::notFound('Module mod_dharma_slider is not installed or is disabled on this site.');
        }
    }

    protected static function requireManage(ToolContext $context): void
    {
        self::requireAvailable($context);
        $context->requireCan('core.manage', 'com_modules', 'view site modules');
    }

    protected static function requireCreateModule(ToolContext $context): void
    {
        self::requireAvailable($context);
        $context->requireCan('core.create', 'com_modules', 'create slider modules');
    }

    protected static function requireEditModule(ToolContext $context, int $id): object
    {
        self::requireAvailable($context);
        $row = SliderHelper::loadModuleRow($context, $id);
        $context->requireCan('core.edit', 'com_modules.module.' . $id, 'edit this slider module');

        return $row;
    }

    protected static function requireEditStateModule(ToolContext $context, int $id): object
    {
        self::requireAvailable($context);
        $row = SliderHelper::loadModuleRow($context, $id);
        $context->requireCan('core.edit.state', 'com_modules.module.' . $id, 'change the state of this slider module');

        return $row;
    }

    protected static function parseMenuAssignmentSchema(): array
    {
        return [
            'type' => 'object',
            'description' => 'Menu-page assignment: mode is all, none, only, or except. For only/except, pass menu_item_ids (e.g. [101] for home page).',
            'properties' => [
                'mode' => ['type' => 'string', 'enum' => ['all', 'none', 'only', 'except']],
                'menu_item_ids' => [
                    'type' => 'array',
                    'items' => ['type' => 'integer', 'minimum' => 2],
                    'maxItems' => 100,
                    'uniqueItems' => true,
                ],
            ],
            'required' => ['mode'],
            'additionalProperties' => false,
        ];
    }

    /** JSON Schema полей одного слайда (`slides.xml` + `tmpl/default.php`). */
    protected static function slideProperties(): array
    {
        return [
            'title' => self::str('Slide heading (optional).'),
            'title_color' => self::str('Heading 6-digit hex color, e.g. "#102246".', ['pattern' => '^#[0-9a-fA-F]{6}$']),
            'subtitle' => self::str('Subtitle text. Supports line breaks (\n). Tip: if 2+ lines all start with "• ", the slider automatically renders a two-column checkmark list (or pass checklist_items instead).'),
            'checklist_items' => [
                'type' => 'array',
                'items' => ['type' => 'string'],
                'minItems' => 2,
                'description' => 'Alternative to subtitle: array of 2+ single-line strings automatically formatted into a checkmark list ("• item"). Cannot be combined with subtitle.',
            ],
            'subtitle_color' => self::str('Subtitle 6-digit hex color, e.g. "#102246".', ['pattern' => '^#[0-9a-fA-F]{6}$']),
            'background' => self::str('Slide background 6-digit hex color, e.g. "#e8f4f2".', ['pattern' => '^#[0-9a-fA-F]{6}$']),
            'image' => self::str('Background image path under images/, e.g. from slider.image_upload. Pass "" to clear.'),
            'text_shade' => self::bool('Show a soft blurred backdrop under text for readability (default true).'),
            'text_shade_color' => self::str('Backdrop 6-digit hex color when text_shade is enabled, e.g. "#ffffff".', ['pattern' => '^#[0-9a-fA-F]{6}$']),
            'text_shade_transparency' => self::int('Backdrop transparency percentage 0..100 (default 12; higher = more transparent).', ['minimum' => 0, 'maximum' => 100]),
            'button1_text' => self::str('Primary button label (empty string hides button).'),
            'button1_url' => self::str('Primary button URL (relative path, http(s), tel: or mailto:). Required when button1_text is set.'),
            'button1_class' => self::str('Primary button CSS classes (e.g. "dharma-slider__button" or template class like "knopka ripple-hover").'),
            'button1_icon' => self::str('Primary button icon CSS class (e.g. "ar-arrow", "ico-phone-outline", or "" for none).'),
            'button1_target' => ['type' => 'string', 'enum' => ['same', 'new'], 'description' => 'Open primary button link in same tab ("same") or new tab ("new").'],
            'button2_text' => self::str('Secondary button label (empty string hides button).'),
            'button2_url' => self::str('Secondary button URL (relative path, http(s), tel: or mailto:). Required when button2_text is set.'),
            'button2_class' => self::str('Secondary button CSS classes (e.g. "dharma-slider__button dharma-slider__button--secondary" or "knopka2"/"knopka3").'),
            'button2_icon' => self::str('Secondary button icon CSS class (or "" for none).'),
            'button2_target' => ['type' => 'string', 'enum' => ['same', 'new'], 'description' => 'Open secondary button link in same tab ("same") or new tab ("new").'],
        ];
    }

    /** Извлекает только разрешённые поля слайда из аргументов. */
    protected static function pickSlideFields(array $source): array
    {
        $allowed = array_merge(SliderHelper::SLIDE_KEYS, ['checklist_items']);
        $picked = [];
        foreach ($allowed as $key) {
            if (\array_key_exists($key, $source)) {
                $picked[$key] = $source[$key];
            }
        }

        return $picked;
    }

    /** Краткое резюме слайда для превью без лишнего шума. */
    protected static function slidePreviewSummary(array $slide): array
    {
        return [
            'title' => (string) ($slide['title'] ?? ''),
            'subtitle_mode' => SliderHelper::analyzeSubtitle((string) ($slide['subtitle'] ?? ''))['mode'],
            'image' => (string) ($slide['image'] ?? ''),
            'background' => (string) ($slide['background'] ?? ''),
            'text_shade' => (int) ($slide['text_shade'] ?? 1) === 1,
            'button1' => trim((string) ($slide['button1_text'] ?? '')) !== '' ? [
                'text' => $slide['button1_text'],
                'url' => $slide['button1_url'] ?? '',
                'class' => $slide['button1_class'] ?? '',
            ] : null,
            'button2' => trim((string) ($slide['button2_text'] ?? '')) !== '' ? [
                'text' => $slide['button2_text'],
                'url' => $slide['button2_url'] ?? '',
                'class' => $slide['button2_class'] ?? '',
            ] : null,
        ];
    }

    protected static function validatePosition(mixed $value): string
    {
        if (!\is_string($value) || preg_match('/^[^\s\x00-\x1f]{1,50}$/u', trim($value)) !== 1) {
            throw ToolException::validation("Parameter 'position' must be a non-empty template position name without spaces (max 50 characters).");
        }

        return trim($value);
    }

    protected static function validateLayout(mixed $value): string
    {
        if (!\is_string($value) || preg_match('/^(?:_|[A-Za-z0-9_\-]+):[A-Za-z0-9_\-]+$/D', trim($value)) !== 1) {
            throw ToolException::validation("Parameter 'layout' must look like '_:default' or '<template>:<layout>'.");
        }

        return trim($value);
    }

    protected static function requireIntInRange(array $arguments, string $key, int $min, ?int $max = null): int
    {
        $val = self::requireInt($arguments, $key);
        if ($val < $min || ($max !== null && $val > $max)) {
            $bound = $max === null ? ">= $min" : "$min..$max";
            throw ToolException::validation("Parameter '$key' must be an integer ($bound).");
        }

        return $val;
    }

    protected static function optionalIntInRange(array $arguments, string $key, int $min, ?int $max = null): ?int
    {
        $val = self::optionalInt($arguments, $key);
        if ($val === null) {
            return null;
        }
        if ($val < $min || ($max !== null && $val > $max)) {
            $bound = $max === null ? ">= $min" : "$min..$max";
            throw ToolException::validation("Parameter '$key' must be an integer ($bound).");
        }

        return $val;
    }
}
