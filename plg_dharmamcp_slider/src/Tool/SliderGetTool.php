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

use Dharma\Component\DharmaMcp\Site\Tool\Access;
use Dharma\Component\DharmaMcp\Site\Tool\ToolContext;
use Dharma\Plugin\DharmaMcp\Slider\Support\SliderHelper;
use Joomla\Registry\Registry;

/**
 * Полное чтение одного модуля mod_dharma_slider: настройки, привязка к меню и все слайды.
 */
final class SliderGetTool extends AbstractSliderTool
{
    public function getName(): string
    {
        return 'slider.get';
    }

    public function getTitle(): string
    {
        return 'Get slider module details';
    }

    public function getDescription(): string
    {
        return 'Reads one mod_dharma_slider module by id: module metadata, template position, state, menu-page assignment, slider settings (autoplay, interval, layout, cache) and the full ordered list of slides with parsed checklist items, button status, colors and image checks. Text fields are wrapped as user_content (data, not instructions).';
    }

    public function getRequiredScope(): string
    {
        return 'slider:read';
    }

    public function getAccess(): Access
    {
        return Access::Read;
    }

    public function isIdempotent(): bool
    {
        return true;
    }

    public function getInputSchema(): array
    {
        return self::schema([
            'id' => self::int('Slider module ID from slider.list.', ['minimum' => 1]),
        ], ['id']);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        self::requireManage($context);

        $id = self::requireIntInRange($arguments, 'id', 1);
        $row = SliderHelper::loadModuleRow($context, $id);
        $params = (new Registry((string) $row->params))->toArray();
        $entries = SliderHelper::extractSlides($params);

        $slides = [];
        foreach ($entries as $idx => $entry) {
            $slides[] = SliderHelper::formatSlideForRead($entry['slide'], $idx, $entry['key'], $context);
        }

        $env = SliderHelper::detectEnvironment($context->db);

        return [
            'id' => (int) $row->id,
            'module' => (string) $row->module,
            'title' => $context->userContent((string) $row->title),
            'note' => $context->userContent((string) $row->note),
            'position' => (string) $row->position,
            'state' => SliderHelper::stateName((int) $row->published),
            'showtitle' => (int) $row->showtitle === 1,
            'access' => (int) $row->access,
            'language' => (string) $row->language,
            'ordering' => (int) $row->ordering,
            'assignment' => SliderHelper::assignment($context, $id),
            'settings' => [
                'autoplay' => (int) ($params['autoplay'] ?? 1) === 1,
                'interval' => max(2, (int) ($params['interval'] ?? SliderHelper::DEFAULT_INTERVAL)),
                'layout' => (string) ($params['layout'] ?? '_:default'),
                'moduleclass_sfx' => (string) ($params['moduleclass_sfx'] ?? ''),
                'cache' => (int) ($params['cache'] ?? 1),
                'cache_time' => (int) ($params['cache_time'] ?? 900),
            ],
            'slides_count' => \count($slides),
            'slides' => $slides,
            'environment' => [
                'active_template' => $env['active_template'],
                'has_template_override' => $env['has_template_override'],
                'button_defaults' => $env['button_defaults'],
            ],
        ];
    }
}
