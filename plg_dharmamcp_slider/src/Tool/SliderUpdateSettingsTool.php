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
 * Обновление общих настроек модуля mod_dharma_slider без затрагивания массива слайдов.
 * Сохраняет текущую привязку к меню (#__modules_menu), если menu_assignment не передан.
 */
final class SliderUpdateSettingsTool extends AbstractSliderTool
{
    public function getName(): string
    {
        return 'slider.update_settings';
    }

    public function getTitle(): string
    {
        return 'Update slider module settings';
    }

    public function getDescription(): string
    {
        return 'Updates general settings of one mod_dharma_slider module without modifying its slides: module title, note, template position, showtitle, language, autoplay, interval, layout, moduleclass_sfx, cache settings and optionally menu_assignment. Preserves existing menu assignments when menu_assignment is omitted. Live sliders update immediately, so confirmation applies.';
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
            'title' => self::str('New module title.', ['minLength' => 1, 'maxLength' => 255]),
            'note' => self::str('Administrator note (pass "" to clear).', ['maxLength' => 255]),
            'position' => self::str('New template module position.', ['minLength' => 1, 'maxLength' => 50]),
            'showtitle' => self::bool('Show module heading on site.'),
            'language' => self::str('Content language tag ("*" or e.g. "ru-RU").'),
            'autoplay' => self::bool('Enable automatic slide rotation.'),
            'interval' => self::int('Autoplay interval in seconds (2..120).', ['minimum' => 2, 'maximum' => 120]),
            'layout' => self::str('Module layout, e.g. "_:default" (see slider.info available_layouts).'),
            'moduleclass_sfx' => self::str('Module CSS class suffix (pass "" to clear).', ['maxLength' => 120]),
            'cache' => self::int('Caching mode: 1 = use global, 0 = no caching.', ['enum' => [0, 1]]),
            'cache_time' => self::int('Cache lifetime in seconds (0..86400).', ['minimum' => 0, 'maximum' => 86400]),
            'menu_assignment' => self::parseMenuAssignmentSchema(),
        ], ['id']);
    }

    public function preview(array $arguments, ToolContext $context): ?array
    {
        $prepared = $this->prepare($arguments, $context);

        return [
            'id' => $prepared['id'],
            'title' => $context->userContent((string) $prepared['row']->title),
            'state' => SliderHelper::stateName((int) $prepared['row']->published),
            'changes' => $prepared['preview_changes'],
            'preserve_menu_assignment' => $prepared['assignment'] === null,
        ];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $prepared = $this->prepare($arguments, $context);

        SliderHelper::saveModule($context, $prepared['id'], $prepared['changes'], $prepared['assignment']);
        $updated = SliderHelper::loadModuleRow($context, $prepared['id']);
        $params = (new Registry((string) $updated->params))->toArray();

        return [
            'id' => $prepared['id'],
            'title' => $context->userContent((string) $updated->title),
            'state' => SliderHelper::stateName((int) $updated->published),
            'position' => (string) $updated->position,
            'showtitle' => (int) $updated->showtitle === 1,
            'language' => (string) $updated->language,
            'assignment' => SliderHelper::assignment($context, $prepared['id']),
            'settings' => [
                'autoplay' => (int) ($params['autoplay'] ?? 1) === 1,
                'interval' => max(2, (int) ($params['interval'] ?? SliderHelper::DEFAULT_INTERVAL)),
                'layout' => (string) ($params['layout'] ?? '_:default'),
                'moduleclass_sfx' => (string) ($params['moduleclass_sfx'] ?? ''),
                'cache' => (int) ($params['cache'] ?? 1),
                'cache_time' => (int) ($params['cache_time'] ?? 900),
            ],
            'slides_count' => \count(SliderHelper::extractSlides($params)),
        ];
    }

    private function prepare(array $arguments, ToolContext $context): array
    {
        $id = self::requireIntInRange($arguments, 'id', 1);
        $row = self::requireEditModule($context, $id);
        $params = (new Registry((string) $row->params))->toArray();

        $changes = [];
        $previewChanges = [];
        $paramChanged = false;

        if (\array_key_exists('title', $arguments)) {
            $title = trim(self::requireString($arguments, 'title'));
            if (mb_strlen($title) > 255) {
                throw ToolException::validation("Parameter 'title' must be at most 255 characters.");
            }
            $changes['title'] = $title;
            $previewChanges['title'] = ['from' => (string) $row->title, 'to' => $title];
        }

        if (\array_key_exists('note', $arguments)) {
            $note = self::optionalString($arguments, 'note');
            if ($note === null) {
                if (!\is_string($arguments['note'])) {
                    throw ToolException::validation("Parameter 'note' must be a string.");
                }
                $note = '';
            }
            $note = trim($note);
            if (mb_strlen($note) > 255) {
                throw ToolException::validation("Parameter 'note' must be at most 255 characters.");
            }
            $changes['note'] = $note;
            $previewChanges['note'] = ['from' => (string) $row->note, 'to' => $note];
        }

        if (\array_key_exists('position', $arguments)) {
            $pos = self::validatePosition($arguments['position']);
            $changes['position'] = $pos;
            $previewChanges['position'] = ['from' => (string) $row->position, 'to' => $pos];
        }

        if (\array_key_exists('showtitle', $arguments)) {
            $showtitle = SliderHelper::parseBoolToInt($arguments['showtitle'], 'showtitle');
            $changes['showtitle'] = $showtitle;
            $previewChanges['showtitle'] = ['from' => (int) $row->showtitle === 1, 'to' => $showtitle === 1];
        }

        if (\array_key_exists('language', $arguments)) {
            $lang = trim(self::requireString($arguments, 'language'));
            if ($lang !== '*' && preg_match('/^[a-z]{2,3}-[A-Z]{2}$/D', $lang) !== 1) {
                throw ToolException::validation("Parameter 'language' must be '*' or a language tag like 'ru-RU'.");
            }
            $changes['language'] = $lang;
            $previewChanges['language'] = ['from' => (string) $row->language, 'to' => $lang];
        }

        if (\array_key_exists('autoplay', $arguments)) {
            $autoplay = SliderHelper::parseBoolToInt($arguments['autoplay'], 'autoplay');
            $previewChanges['autoplay'] = ['from' => (int) ($params['autoplay'] ?? 1) === 1, 'to' => $autoplay === 1];
            $params['autoplay'] = (string) $autoplay;
            $paramChanged = true;
        }

        if (\array_key_exists('interval', $arguments)) {
            $interval = self::requireIntInRange($arguments, 'interval', 2, 120);
            $previewChanges['interval'] = ['from' => (int) ($params['interval'] ?? SliderHelper::DEFAULT_INTERVAL), 'to' => $interval];
            $params['interval'] = $interval;
            $paramChanged = true;
        }

        if (\array_key_exists('layout', $arguments)) {
            $layout = self::validateLayout($arguments['layout']);
            $previewChanges['layout'] = ['from' => (string) ($params['layout'] ?? '_:default'), 'to' => $layout];
            $params['layout'] = $layout;
            $paramChanged = true;
        }

        if (\array_key_exists('moduleclass_sfx', $arguments)) {
            $sfx = SliderHelper::validateClassTokens($arguments['moduleclass_sfx'], 'moduleclass_sfx');
            $previewChanges['moduleclass_sfx'] = ['from' => (string) ($params['moduleclass_sfx'] ?? ''), 'to' => $sfx];
            $params['moduleclass_sfx'] = $sfx;
            $paramChanged = true;
        }

        if (\array_key_exists('cache', $arguments)) {
            $cache = self::requireIntInRange($arguments, 'cache', 0, 1);
            $previewChanges['cache'] = ['from' => (int) ($params['cache'] ?? 1), 'to' => $cache];
            $params['cache'] = $cache;
            $paramChanged = true;
        }

        if (\array_key_exists('cache_time', $arguments)) {
            $cacheTime = self::requireIntInRange($arguments, 'cache_time', 0, 86400);
            $previewChanges['cache_time'] = ['from' => (int) ($params['cache_time'] ?? 900), 'to' => $cacheTime];
            $params['cache_time'] = $cacheTime;
            $paramChanged = true;
        }

        if ($paramChanged) {
            $changes['params'] = $params;
        }

        $assignment = \array_key_exists('menu_assignment', $arguments)
            ? SliderHelper::parseMenuAssignment($arguments['menu_assignment'], $context, true)
            : null;
        if ($assignment !== null) {
            $previewChanges['menu_assignment'] = [
                'from' => SliderHelper::assignment($context, $id),
                'to' => ['assignment' => $assignment['mode'], 'pages' => $assignment['pages']],
            ];
        }

        if ($previewChanges === []) {
            throw ToolException::validation('Pass at least one setting field or menu_assignment to update.');
        }

        return [
            'id' => $id,
            'row' => $row,
            'changes' => $changes,
            'assignment' => $assignment,
            'preview_changes' => $previewChanges,
        ];
    }
}
