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
 * Частичное обновление одного слайда по индексу (0-based) и опциональное перемещение на новую позицию.
 */
final class SliderSlideUpdateTool extends AbstractSliderTool
{
    public function getName(): string
    {
        return 'slider.slide_update';
    }

    public function getTitle(): string
    {
        return 'Update one slide in a slider module';
    }

    public function getDescription(): string
    {
        return 'Partially updates selected fields of one slide by 0-based index (read from slider.get) and optionally moves it to move_to. Omitted fields remain unchanged; pass "" to clear image or button text. Preserves all other slides and menu assignments. Modifies live slider if published.';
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
            'index' => self::int('Current 0-based index of the slide from slider.get.', ['minimum' => 0]),
            'move_to' => self::int('Optional new 0-based index for this slide after updating.', ['minimum' => 0]),
        ] + self::slideProperties(), ['id', 'index']);
    }

    public function preview(array $arguments, ToolContext $context): ?array
    {
        $prepared = $this->prepare($arguments, $context);

        return [
            'action' => 'Update slide in slider module',
            'id' => $prepared['id'],
            'title' => $context->userContent((string) $prepared['row']->title),
            'module_state' => SliderHelper::stateName((int) $prepared['row']->published),
            'index' => $prepared['index'],
            'move_to' => $prepared['target_index'],
            'changed_fields' => array_keys($prepared['patch']),
            'before' => self::slidePreviewSummary($prepared['before_slide']),
            'after' => self::slidePreviewSummary($prepared['updated_slide']),
        ];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $prepared = $this->prepare($arguments, $context);
        $params = $prepared['params'];
        $params['slides'] = SliderHelper::packSlides($prepared['slides']);

        SliderHelper::saveModule($context, $prepared['id'], ['params' => $params]);

        $finalIdx = $prepared['target_index'];

        return [
            'id' => $prepared['id'],
            'index' => $finalIdx,
            'moved_from' => $prepared['index'] !== $finalIdx ? $prepared['index'] : null,
            'slides_count' => \count($prepared['slides']),
            'slide' => SliderHelper::formatSlideForRead($prepared['updated_slide'], $finalIdx, 'slides' . $finalIdx, $context),
        ];
    }

    private function prepare(array $arguments, ToolContext $context): array
    {
        $id = self::requireIntInRange($arguments, 'id', 1);
        $index = self::requireIntInRange($arguments, 'index', 0);
        $moveTo = self::optionalIntInRange($arguments, 'move_to', 0);
        $patch = self::pickSlideFields($arguments);

        if ($patch === [] && $moveTo === null) {
            throw ToolException::validation('Pass at least one slide field or move_to to update.');
        }

        $row = self::requireEditModule($context, $id);
        $params = (new Registry((string) $row->params))->toArray();
        $slides = array_map(
            static fn (array $entry): array => $entry['slide'],
            SliderHelper::extractSlides($params)
        );
        $count = \count($slides);

        if ($index >= $count) {
            throw ToolException::notFound("Slide index $index does not exist (slider has $count slides).");
        }
        if ($moveTo !== null && $moveTo >= $count) {
            $max = $count - 1;
            throw ToolException::validation("Parameter 'move_to' ($moveTo) is out of bounds for slider with $count slides (valid 0..$max).");
        }

        $env = SliderHelper::detectEnvironment($context->db);
        $beforeSlide = $slides[$index];
        $updatedSlide = SliderHelper::normalizeSlideForSave(
            $patch,
            $env['button_defaults'],
            $beforeSlide,
            false
        );

        $hasContent = trim(
            (string) $updatedSlide['title']
            . (string) $updatedSlide['subtitle']
            . (string) $updatedSlide['image']
            . (string) $updatedSlide['button1_text']
            . (string) $updatedSlide['button2_text']
        ) !== '';
        if (!$hasContent) {
            throw ToolException::validation('A slide cannot have all content fields cleared; use slider.slide_remove to delete it.');
        }

        $slides[$index] = $updatedSlide;
        $targetIndex = $moveTo ?? $index;
        if ($targetIndex !== $index) {
            $moved = array_splice($slides, $index, 1);
            array_splice($slides, $targetIndex, 0, $moved);
        }

        return [
            'id' => $id,
            'row' => $row,
            'params' => $params,
            'index' => $index,
            'target_index' => $targetIndex,
            'patch' => $patch,
            'before_slide' => $beforeSlide,
            'updated_slide' => $updatedSlide,
            'slides' => $slides,
        ];
    }
}
