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
use Dharma\Component\DharmaMcp\Site\Tool\ToolException;
use Dharma\Plugin\DharmaMcp\Slider\Support\SliderHelper;
use Joomla\Registry\Registry;

/**
 * Добавление нового слайда в модуль mod_dharma_slider в конец или на позицию insert_at (0-based).
 */
final class SliderSlideAddTool extends AbstractSliderTool
{
    public function getName(): string
    {
        return 'slider.slide_add';
    }

    public function getTitle(): string
    {
        return 'Add a slide to a slider module';
    }

    public function getDescription(): string
    {
        return 'Adds a new slide to a mod_dharma_slider module (appended at the end, or inserted at 0-based insert_at) while preserving all existing slides and menu assignments. Upload images first with slider.image_upload. Pass checklist_items (2+ strings) or "• "-prefixed lines in subtitle for a checkmark list. Modifies the slider immediately if published.';
    }

    public function getRequiredScope(): string
    {
        return 'slider:write';
    }

    public function getAccess(): Access
    {
        return Access::Write;
    }

    public function isIdempotent(): bool
    {
        return false;
    }

    public function getInputSchema(): array
    {
        return self::schema([
            'id' => self::int('Slider module ID from slider.list.', ['minimum' => 1]),
            'insert_at' => self::int('Optional 0-based position to insert at (0 = first; omit to append at end).', ['minimum' => 0]),
        ] + self::slideProperties(), ['id']);
    }

    public function preview(array $arguments, ToolContext $context): ?array
    {
        $prepared = $this->prepare($arguments, $context);

        return [
            'action' => 'Add slide to slider module',
            'id' => $prepared['id'],
            'title' => $context->userContent((string) $prepared['row']->title),
            'module_state' => SliderHelper::stateName((int) $prepared['row']->published),
            'insert_at' => $prepared['insert_at'],
            'new_slides_count' => \count($prepared['slides']),
            'slide' => self::slidePreviewSummary($prepared['new_slide']),
        ];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $prepared = $this->prepare($arguments, $context);
        $params = $prepared['params'];
        $params['slides'] = SliderHelper::packSlides($prepared['slides']);

        SliderHelper::saveModule($context, $prepared['id'], ['params' => $params]);

        $pos = $prepared['insert_at'];

        return [
            'id' => $prepared['id'],
            'inserted_index' => $pos,
            'slides_count' => \count($prepared['slides']),
            'slide' => SliderHelper::formatSlideForRead($prepared['new_slide'], $pos, 'slides' . $pos, $context),
        ];
    }

    private function prepare(array $arguments, ToolContext $context): array
    {
        $id = self::requireIntInRange($arguments, 'id', 1);
        $row = self::requireEditModule($context, $id);
        $params = (new Registry((string) $row->params))->toArray();
        $slides = array_map(
            static fn (array $entry): array => $entry['slide'],
            SliderHelper::extractSlides($params)
        );
        $count = \count($slides);

        $insertAt = self::optionalIntInRange($arguments, 'insert_at', 0);
        if ($insertAt === null) {
            $insertAt = $count;
        } elseif ($insertAt > $count) {
            throw ToolException::validation("Parameter 'insert_at' ($insertAt) is out of bounds for slider with $count slides (valid 0..$count).");
        }

        $env = SliderHelper::detectEnvironment($context->db);
        $newSlide = SliderHelper::normalizeSlideForSave(
            self::pickSlideFields($arguments),
            $env['button_defaults'],
            null,
            true
        );

        $hasContent = trim(
            (string) $newSlide['title']
            . (string) $newSlide['subtitle']
            . (string) $newSlide['image']
            . (string) $newSlide['button1_text']
            . (string) $newSlide['button2_text']
        ) !== '';
        if (!$hasContent) {
            throw ToolException::validation('Pass at least one slide content field (title, subtitle, checklist_items, image, button1_text, or button2_text).');
        }

        array_splice($slides, $insertAt, 0, [$newSlide]);

        return [
            'id' => $id,
            'row' => $row,
            'params' => $params,
            'slides' => $slides,
            'insert_at' => $insertAt,
            'new_slide' => $newSlide,
        ];
    }
}
