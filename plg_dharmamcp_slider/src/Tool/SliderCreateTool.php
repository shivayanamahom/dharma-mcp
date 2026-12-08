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

/**
 * Создание нового модуля mod_dharma_slider в статусе черновика (unpublished).
 */
final class SliderCreateTool extends AbstractSliderTool
{
    public function getName(): string
    {
        return 'slider.create';
    }

    public function getTitle(): string
    {
        return 'Create a draft slider module';
    }

    public function getDescription(): string
    {
        return 'Creates a new mod_dharma_slider site module always as an UNPUBLISHED draft, optionally with initial slides, autoplay settings, layout and menu assignment. Check template positions with slider.info first. Publish it later with slider.set_state after the owner agrees.';
    }

    public function getRequiredScope(): string
    {
        return 'slider:write';
    }

    public function getAccess(): Access
    {
        return Access::Draft;
    }

    public function isIdempotent(): bool
    {
        return false;
    }

    public function getInputSchema(): array
    {
        return self::schema([
            'title' => self::str('Module title.', ['minLength' => 1, 'maxLength' => 255]),
            'position' => self::str('Template module position, e.g. "banner". See slider.info template_positions.', ['minLength' => 1, 'maxLength' => 50]),
            'note' => self::str('Optional internal administrator note.', ['maxLength' => 255]),
            'showtitle' => self::bool('Show module heading on site (default false).'),
            'language' => self::str('Content language tag (e.g. "*" or "ru-RU"; default "*").'),
            'autoplay' => self::bool('Enable automatic slide rotation (default true).'),
            'interval' => self::int('Autoplay interval in seconds (2..120; default 8).', ['minimum' => 2, 'maximum' => 120]),
            'layout' => self::str('Module layout, e.g. "_:default" (see slider.info available_layouts).'),
            'moduleclass_sfx' => self::str('Optional module CSS class suffix.', ['maxLength' => 120]),
            'menu_assignment' => self::parseMenuAssignmentSchema(),
            'slides' => [
                'type' => 'array',
                'description' => 'Optional list of initial slides.',
                'maxItems' => 50,
                'items' => [
                    'type' => 'object',
                    'properties' => self::slideProperties(),
                    'additionalProperties' => false,
                ],
            ],
        ], ['title', 'position']);
    }

    public function preview(array $arguments, ToolContext $context): ?array
    {
        $prepared = $this->prepare($arguments, $context);

        return [
            'action' => 'Create unpublished draft slider module',
            'title' => $context->userContent($prepared['data']['title']),
            'position' => $prepared['data']['position'],
            'state' => 'unpublished',
            'assignment' => [
                'mode' => $prepared['assignment']['mode'],
                'menu_item_ids' => $prepared['assignment']['pages'],
            ],
            'autoplay' => (int) $prepared['data']['params']['autoplay'] === 1,
            'interval' => (int) $prepared['data']['params']['interval'],
            'layout' => $prepared['data']['params']['layout'],
            'slides_count' => \count($prepared['slides']),
            'slides_preview' => array_map([self::class, 'slidePreviewSummary'], $prepared['slides']),
        ];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $prepared = $this->prepare($arguments, $context);

        $context->app->getLanguage()->load('com_modules', JPATH_ADMINISTRATOR);
        $model = $context->model('com_modules', 'Module');
        if (!$model->save($prepared['data'])) {
            $err = method_exists($model, 'getError') ? $model->getError() : null;
            throw ToolException::validation('Joomla could not create the slider module' . ($err ? ': ' . strip_tags((string) $err) : '.'));
        }

        $id = (int) $model->getState('module.id');
        SliderHelper::cleanCaches(true);

        return [
            'id' => $id,
            'state' => 'unpublished',
            'title' => $context->userContent($prepared['data']['title']),
            'position' => $prepared['data']['position'],
            'assignment' => SliderHelper::assignment($context, $id),
            'slides_count' => \count($prepared['slides']),
        ];
    }

    private function prepare(array $arguments, ToolContext $context): array
    {
        self::requireCreateModule($context);

        $title = trim(self::requireString($arguments, 'title'));
        if ($title === '' || mb_strlen($title) > 255) {
            throw ToolException::validation("Parameter 'title' must be a non-empty string up to 255 characters.");
        }
        $position = self::validatePosition($arguments['position'] ?? null);

        $note = trim((string) (self::optionalString($arguments, 'note') ?? ''));
        if (mb_strlen($note) > 255) {
            throw ToolException::validation("Parameter 'note' must be at most 255 characters.");
        }

        $showtitle = \array_key_exists('showtitle', $arguments)
            ? SliderHelper::parseBoolToInt($arguments['showtitle'], 'showtitle')
            : 0;

        $language = trim((string) (self::optionalString($arguments, 'language') ?? '*'));
        if ($language !== '*' && preg_match('/^[a-z]{2,3}-[A-Z]{2}$/D', $language) !== 1) {
            throw ToolException::validation("Parameter 'language' must be '*' or a language tag like 'ru-RU'.");
        }

        $autoplay = \array_key_exists('autoplay', $arguments)
            ? SliderHelper::parseBoolToInt($arguments['autoplay'], 'autoplay')
            : 1;

        $interval = self::optionalIntInRange($arguments, 'interval', 2, 120) ?? SliderHelper::DEFAULT_INTERVAL;
        $layout = \array_key_exists('layout', $arguments)
            ? self::validateLayout($arguments['layout'])
            : '_:default';
        $sfx = \array_key_exists('moduleclass_sfx', $arguments)
            ? SliderHelper::validateClassTokens($arguments['moduleclass_sfx'], 'moduleclass_sfx')
            : '';

        $assignment = \array_key_exists('menu_assignment', $arguments)
            ? SliderHelper::parseMenuAssignment($arguments['menu_assignment'], $context, true)
            : SliderHelper::parseMenuAssignment(['mode' => 'all'], $context, false);

        $env = SliderHelper::detectEnvironment($context->db);
        $rawSlides = $arguments['slides'] ?? [];
        if (!\is_array($rawSlides) || !array_is_list($rawSlides) || \count($rawSlides) > 50) {
            throw ToolException::validation("Parameter 'slides' must be an array of up to 50 slide objects.");
        }

        $slides = [];
        foreach ($rawSlides as $idx => $item) {
            if (!\is_array($item)) {
                throw ToolException::validation("slides[$idx] must be an object.");
            }
            $slide = SliderHelper::normalizeSlideForSave(self::pickSlideFields($item), $env['button_defaults'], null, true);
            $slides[] = $slide;
        }

        return [
            'slides' => $slides,
            'assignment' => $assignment,
            'data' => [
                'id' => 0,
                'title' => $title,
                'note' => $note,
                'module' => SliderHelper::MODULE_NAME,
                'client_id' => 0,
                'position' => $position,
                'published' => 0,
                'access' => 1,
                'showtitle' => $showtitle,
                'language' => $language,
                'content' => '',
                'params' => [
                    'autoplay' => (string) $autoplay,
                    'interval' => $interval,
                    'slides' => SliderHelper::packSlides($slides),
                    'layout' => $layout,
                    'moduleclass_sfx' => $sfx,
                    'cache' => 1,
                    'cache_time' => 900,
                    'cachemode' => 'static',
                ],
                'assignment' => $assignment['assignment'],
                'assigned' => $assignment['assigned'],
            ],
        ];
    }
}
