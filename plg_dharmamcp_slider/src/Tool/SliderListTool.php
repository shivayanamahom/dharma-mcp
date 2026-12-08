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
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

/**
 * Список модулей mod_dharma_slider на сайте с фильтрами по состоянию и позиции.
 */
final class SliderListTool extends AbstractSliderTool
{
    public function getName(): string
    {
        return 'slider.list';
    }

    public function getTitle(): string
    {
        return 'List slider modules';
    }

    public function getDescription(): string
    {
        return 'Lists mod_dharma_slider site modules with their id, title, template position, state, page assignment, autoplay settings and a short slide preview. Filter by state (published, unpublished, archived, trashed) or position. By default excludes trashed modules. Use slider.get for full slide details.';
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
            'state' => self::str('Filter by publication state (by default excludes trashed).', ['enum' => ['published', 'unpublished', 'archived', 'trashed']]),
            'position' => self::str('Filter by template position, e.g. "banner".'),
        ] + self::paging(50));
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        self::requireManage($context);

        $state = self::oneOf($arguments, 'state', ['published', 'unpublished', 'archived', 'trashed']);
        $position = self::optionalString($arguments, 'position');
        [$limit, $offset] = $context->page($arguments, 20, 50);

        $db = $context->db;
        $moduleName = SliderHelper::MODULE_NAME;
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__modules'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('module') . ' = :module')
            ->bind(':module', $moduleName, ParameterType::STRING);

        if ($state !== null) {
            $stateInt = SliderHelper::STATES[$state];
            $query->where($db->quoteName('published') . ' = :state')
                ->bind(':state', $stateInt, ParameterType::INTEGER);
        } else {
            $query->where($db->quoteName('published') . ' >= 0');
        }

        if ($position !== null && trim($position) !== '') {
            $posClean = self::validatePosition($position);
            $query->where($db->quoteName('position') . ' = :position')
                ->bind(':position', $posClean, ParameterType::STRING);
        }

        $countQuery = clone $query;
        $countQuery->clear('select')->select('COUNT(*)');
        $total = (int) $db->setQuery($countQuery)->loadResult();

        $query->order($db->quoteName('position') . ' ASC, ' . $db->quoteName('ordering') . ' ASC, ' . $db->quoteName('id') . ' ASC');
        $rows = $db->setQuery($query, $offset, $limit)->loadObjectList() ?: [];

        $modules = [];
        foreach ($rows as $row) {
            $params = (new Registry((string) $row->params))->toArray();
            $slides = SliderHelper::extractSlides($params);

            $preview = [];
            foreach ($slides as $idx => $entry) {
                $raw = $entry['slide'];
                $preview[] = [
                    'index' => $idx,
                    'title' => $context->userContent((string) ($raw['title'] ?? '')),
                    'subtitle_mode' => SliderHelper::analyzeSubtitle((string) ($raw['subtitle'] ?? ''))['mode'],
                ];
            }

            $modules[] = [
                'id' => (int) $row->id,
                'title' => $context->userContent((string) $row->title),
                'note' => $context->userContent((string) $row->note),
                'position' => (string) $row->position,
                'state' => SliderHelper::stateName((int) $row->published),
                'showtitle' => (int) $row->showtitle === 1,
                'access' => (int) $row->access,
                'language' => (string) $row->language,
                'ordering' => (int) $row->ordering,
                'assignment' => SliderHelper::assignment($context, (int) $row->id),
                'autoplay' => (int) ($params['autoplay'] ?? 1) === 1,
                'interval' => max(2, (int) ($params['interval'] ?? SliderHelper::DEFAULT_INTERVAL)),
                'layout' => (string) ($params['layout'] ?? '_:default'),
                'slides_count' => \count($slides),
                'slides_preview' => $preview,
            ];
        }

        return [
            'modules' => $modules,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
        ];
    }
}
