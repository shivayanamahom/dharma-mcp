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

/**
 * Диагностика окружения модуля mod_dharma_slider: версия модуля, активный шаблон, оверрайд,
 * классы кнопок по умолчанию, доступные макеты, позиции шаблона и сводка по модулям слайдера.
 */
final class SliderInfoTool extends AbstractSliderTool
{
    public function getName(): string
    {
        return 'slider.info';
    }

    public function getTitle(): string
    {
        return 'Inspect slider module environment';
    }

    public function getDescription(): string
    {
        return 'Inspects mod_dharma_slider on this site: installed module version, active site template, whether a template override exists, default button CSS classes, available layouts, template positions and counts of existing slider modules. Call this first to learn button classes and layout options.';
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
        return self::schema();
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        self::requireManage($context);

        $env = SliderHelper::detectEnvironment($context->db);

        $db = $context->db;
        $moduleName = SliderHelper::MODULE_NAME;
        $query = $db->createQuery()
            ->select($db->quoteName('published'))
            ->from($db->quoteName('#__modules'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('module') . ' = :module')
            ->bind(':module', $moduleName);
        $states = array_map('intval', $db->setQuery($query)->loadColumn());

        $counts = [
            'total' => \count($states),
            'published' => 0,
            'unpublished' => 0,
            'archived' => 0,
            'trashed' => 0,
        ];
        foreach ($states as $state) {
            $name = SliderHelper::stateName($state);
            if (isset($counts[$name])) {
                $counts[$name]++;
            }
        }

        return [
            'module' => SliderHelper::MODULE_NAME,
            'environment' => $env,
            'modules_count' => $counts,
            'defaults' => [
                'autoplay' => true,
                'interval' => SliderHelper::DEFAULT_INTERVAL,
                'title_color' => SliderHelper::DEFAULT_TITLE_COLOR,
                'subtitle_color' => SliderHelper::DEFAULT_SUBTITLE_COLOR,
                'background' => SliderHelper::DEFAULT_BACKGROUND,
                'text_shade' => true,
                'text_shade_color' => SliderHelper::DEFAULT_SHADE_COLOR,
                'text_shade_transparency' => SliderHelper::DEFAULT_SHADE_TRANSPARENCY,
                'button1_class' => $env['button_defaults']['button1_class'],
                'button2_class' => $env['button_defaults']['button2_class'],
            ],
            'capabilities' => [
                'checklist_subtitle' => 'Pass checklist_items (2+ strings) or multiline subtitle where every line starts with "• " to render a two-column checkmark list.',
                'allowed_button_url_schemes' => ['relative paths', 'http', 'https', 'tel', 'mailto'],
                'slide_targets' => ['same', 'new'],
            ],
        ];
    }
}
