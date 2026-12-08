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
 * Публикация, снятие с публикации или перенос в корзину модуля mod_dharma_slider.
 */
final class SliderSetStateTool extends AbstractSliderTool
{
    public function getName(): string
    {
        return 'slider.set_state';
    }

    public function getTitle(): string
    {
        return 'Set slider module publication state';
    }

    public function getDescription(): string
    {
        return 'Publishes, unpublishes or moves to trash one mod_dharma_slider site module. Publishing or hiding a slider changes what visitors see right away, so confirmation applies.';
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
        return true;
    }

    public function getInputSchema(): array
    {
        return self::schema([
            'id' => self::int('Slider module ID from slider.list.', ['minimum' => 1]),
            'state' => self::str('Target publication state.', ['enum' => ['published', 'unpublished', 'trashed']]),
        ], ['id', 'state']);
    }

    public function preview(array $arguments, ToolContext $context): ?array
    {
        $id = self::requireIntInRange($arguments, 'id', 1);
        $target = self::oneOf($arguments, 'state', ['published', 'unpublished', 'trashed']);
        if ($target === null) {
            throw ToolException::validation("Parameter 'state' is required (published, unpublished, or trashed).");
        }

        $row = self::requireEditStateModule($context, $id);
        $params = (new Registry((string) $row->params))->toArray();

        return [
            'id' => $id,
            'title' => $context->userContent((string) $row->title),
            'position' => (string) $row->position,
            'state' => [
                'from' => SliderHelper::stateName((int) $row->published),
                'to' => $target,
            ],
            'slides_count' => \count(SliderHelper::extractSlides($params)),
        ];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $preview = $this->preview($arguments, $context);
        $id = (int) $preview['id'];
        $target = (string) $preview['state']['to'];
        $targetInt = SliderHelper::STATES[$target];

        if ((string) $preview['state']['from'] === $target) {
            return [
                'id' => $id,
                'state' => $target,
                'unchanged' => true,
            ];
        }

        $context->app->getLanguage()->load('com_modules', JPATH_ADMINISTRATOR);
        $model = $context->model('com_modules', 'Module');
        $ids = [$id];
        if (!$model->publish($ids, $targetInt)) {
            $err = method_exists($model, 'getError') ? $model->getError() : null;
            throw ToolException::validation('Joomla could not change the slider state' . ($err ? ': ' . strip_tags((string) $err) : '.'));
        }

        SliderHelper::cleanCaches(false);

        return [
            'id' => $id,
            'state' => $target,
        ];
    }
}
