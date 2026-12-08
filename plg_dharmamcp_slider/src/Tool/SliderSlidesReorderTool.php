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
 * Изменение порядка слайдов в модуле mod_dharma_slider по полной перестановке индексов 0..N-1.
 */
final class SliderSlidesReorderTool extends AbstractSliderTool
{
    public function getName(): string
    {
        return 'slider.slides_reorder';
    }

    public function getTitle(): string
    {
        return 'Reorder slides in a slider module';
    }

    public function getDescription(): string
    {
        return 'Reorders all slides in a mod_dharma_slider module according to an exact permutation of current 0-based indices (for example [2, 0, 1] moves slide 2 to the front). Preserves every slide and menu assignment. Modifies live slider if published.';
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
            'order' => [
                'type' => 'array',
                'description' => 'Exact permutation of current 0-based slide indices 0..N-1 in desired display order.',
                'items' => ['type' => 'integer', 'minimum' => 0],
                'minItems' => 2,
                'uniqueItems' => true,
            ],
        ], ['id', 'order']);
    }

    public function preview(array $arguments, ToolContext $context): ?array
    {
        $prepared = $this->prepare($arguments, $context);

        $previewOrder = [];
        foreach ($prepared['reordered'] as $newIdx => $slide) {
            $previewOrder[] = [
                'new_index' => $newIdx,
                'from_index' => $prepared['order'][$newIdx],
                'title' => $context->userContent((string) ($slide['title'] ?? '')),
            ];
        }

        return [
            'action' => 'Reorder slider slides',
            'id' => $prepared['id'],
            'title' => $context->userContent((string) $prepared['row']->title),
            'module_state' => SliderHelper::stateName((int) $prepared['row']->published),
            'order' => $prepared['order'],
            'resulting_slides' => $previewOrder,
        ];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $prepared = $this->prepare($arguments, $context);
        $params = $prepared['params'];
        $params['slides'] = SliderHelper::packSlides($prepared['reordered']);

        SliderHelper::saveModule($context, $prepared['id'], ['params' => $params]);

        $out = [];
        foreach ($prepared['reordered'] as $idx => $slide) {
            $out[] = [
                'index' => $idx,
                'title' => $context->userContent((string) ($slide['title'] ?? '')),
            ];
        }

        return [
            'id' => $prepared['id'],
            'slides_count' => \count($prepared['reordered']),
            'slides' => $out,
        ];
    }

    private function prepare(array $arguments, ToolContext $context): array
    {
        $id = self::requireIntInRange($arguments, 'id', 1);
        $order = $arguments['order'] ?? null;
        if (!\is_array($order) || !array_is_list($order)) {
            throw ToolException::validation("Parameter 'order' must be an array of integers.");
        }

        $row = self::requireEditModule($context, $id);
        $params = (new Registry((string) $row->params))->toArray();
        $slides = array_map(
            static fn (array $entry): array => $entry['slide'],
            SliderHelper::extractSlides($params)
        );
        $count = \count($slides);

        if ($count < 2) {
            throw ToolException::validation('Slider must have at least 2 slides to reorder.');
        }

        $expected = range(0, $count - 1);
        $max = $count - 1;
        foreach ($order as $pos => $val) {
            if (!\is_int($val)) {
                throw ToolException::validation("order[$pos] must be an integer.");
            }
        }
        $sorted = $order;
        sort($sorted);
        if ($sorted !== $expected) {
            throw ToolException::validation("Parameter 'order' must be an exact permutation of indices 0..$max.");
        }

        $reordered = [];
        foreach ($order as $oldIdx) {
            $reordered[] = $slides[$oldIdx];
        }

        return [
            'id' => $id,
            'row' => $row,
            'params' => $params,
            'order' => $order,
            'reordered' => $reordered,
        ];
    }
}
