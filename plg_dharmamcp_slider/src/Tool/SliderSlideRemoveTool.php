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
 * Безвозвратное удаление одного слайда по индексу (0-based) из параметров модуля.
 * Картинка на диске не удаляется, чтобы не сломать другие модули или статьи.
 */
final class SliderSlideRemoveTool extends AbstractSliderTool
{
    public function getName(): string
    {
        return 'slider.slide_remove';
    }

    public function getTitle(): string
    {
        return 'Remove a slide from a slider module';
    }

    public function getDescription(): string
    {
        return 'Permanently removes one slide by its 0-based index from a mod_dharma_slider module and re-indexes remaining slides while preserving menu assignments. Uploaded image files on disk are kept. The user must always confirm before removing a slide.';
    }

    public function getRequiredScope(): string
    {
        return 'slider:write';
    }

    public function getAccess(): Access
    {
        return Access::Danger;
    }

    public function isIdempotent(): bool
    {
        return false;
    }

    public function getInputSchema(): array
    {
        return self::schema([
            'id' => self::int('Slider module ID from slider.list.', ['minimum' => 1]),
            'index' => self::int('0-based index of the slide to remove (from slider.get).', ['minimum' => 0]),
        ], ['id', 'index']);
    }

    public function preview(array $arguments, ToolContext $context): ?array
    {
        $prepared = $this->prepare($arguments, $context);

        return [
            'action' => 'Permanently remove slide from slider module (cannot be undone)',
            'id' => $prepared['id'],
            'title' => $context->userContent((string) $prepared['row']->title),
            'module_state' => SliderHelper::stateName((int) $prepared['row']->published),
            'remove_index' => $prepared['index'],
            'slide' => self::slidePreviewSummary($prepared['removed_slide']),
            'remaining_slides_count' => \count($prepared['remaining']),
        ];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $prepared = $this->prepare($arguments, $context);
        $params = $prepared['params'];
        $params['slides'] = SliderHelper::packSlides($prepared['remaining']);

        SliderHelper::saveModule($context, $prepared['id'], ['params' => $params]);

        return [
            'id' => $prepared['id'],
            'removed_index' => $prepared['index'],
            'remaining_slides_count' => \count($prepared['remaining']),
        ];
    }

    private function prepare(array $arguments, ToolContext $context): array
    {
        $id = self::requireIntInRange($arguments, 'id', 1);
        $index = self::requireIntInRange($arguments, 'index', 0);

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

        $removed = $slides[$index];
        array_splice($slides, $index, 1);

        return [
            'id' => $id,
            'row' => $row,
            'params' => $params,
            'index' => $index,
            'removed_slide' => $removed,
            'remaining' => $slides,
        ];
    }
}
