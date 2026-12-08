<?php

/**
 * Dharma MCP — набор «Слайдер».
 *
 * @package    plg_dharmamcp_slider
 * @copyright  (C) 2026 Dharma. Все права защищены.
 * @license    GNU General Public License версии 2 или новее; см. LICENSE.txt
 */

declare(strict_types=1);

namespace Dharma\Plugin\DharmaMcp\Slider\Support;

\defined('_JEXEC') or die;

use Dharma\Component\DharmaMcp\Site\Tool\ImageStore;
use Dharma\Component\DharmaMcp\Site\Tool\ToolContext;
use Dharma\Component\DharmaMcp\Site\Tool\ToolException;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Table\Menu as MenuTable;
use Joomla\CMS\Table\Module as ModuleTable;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

/**
 * Общая логика работы с модулями `mod_dharma_slider`: чтение, проверка полей, привязка к страницам меню,
 * нормализация слайдов (`slides0..slidesN`), режимы подзаголовка/чек-листа и сохранение через `ModuleModel`.
 */
final class SliderHelper
{
    public const MODULE_NAME = 'mod_dharma_slider';

    public const STATES = ['published' => 1, 'unpublished' => 0, 'archived' => 2, 'trashed' => -2];

    public const DEFAULT_BACKGROUND = '#e8f4f2';
    public const DEFAULT_TITLE_COLOR = '#102246';
    public const DEFAULT_SUBTITLE_COLOR = '#102246';
    public const DEFAULT_SHADE_COLOR = '#ffffff';
    public const DEFAULT_SHADE_TRANSPARENCY = 12;
    public const DEFAULT_INTERVAL = 8;

    public const SLIDE_KEYS = [
        'title',
        'title_color',
        'subtitle',
        'subtitle_color',
        'background',
        'image',
        'text_shade',
        'text_shade_color',
        'text_shade_transparency',
        'button1_text',
        'button1_class',
        'button1_icon',
        'button1_url',
        'button1_target',
        'button2_text',
        'button2_class',
        'button2_icon',
        'button2_url',
        'button2_target',
    ];

    /** Установлен и включён ли модуль `mod_dharma_slider` для сайта. */
    public static function isModuleAvailable(DatabaseInterface $db): bool
    {
        $type = 'module';
        $element = self::MODULE_NAME;
        $query = $db->createQuery()
            ->select($db->quoteName('enabled'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('element') . ' = :element')
            ->bind(':type', $type, ParameterType::STRING)
            ->bind(':element', $element, ParameterType::STRING);

        return (int) $db->setQuery($query)->loadResult() === 1;
    }

    /** Загружает строку модуля сайта и проверяет, что это именно `mod_dharma_slider`. */
    public static function loadModuleRow(ToolContext $context, int $id): object
    {
        $db = $context->db;
        $query = $db->createQuery()
            ->select('*')
            ->from($db->quoteName('#__modules'))
            ->where($db->quoteName('id') . ' = :id')
            ->where($db->quoteName('client_id') . ' = 0')
            ->bind(':id', $id, ParameterType::INTEGER);
        $row = $db->setQuery($query)->loadObject();

        if (!$row) {
            throw ToolException::notFound("Site module $id not found.");
        }

        if ((string) $row->module !== self::MODULE_NAME) {
            throw ToolException::validation("Module $id is '{$row->module}', not " . self::MODULE_NAME . '. Use modules.* tools from the content pack for other module types.');
        }

        return $row;
    }

    public static function stateName(int $state): string
    {
        return array_search($state, self::STATES, true) ?: (string) $state;
    }

    /** @return array{assignment: string, pages: int[]} */
    public static function assignment(ToolContext $context, int $id): array
    {
        $db = $context->db;
        $query = $db->createQuery()
            ->select($db->quoteName('menuid'))
            ->from($db->quoteName('#__modules_menu'))
            ->where($db->quoteName('moduleid') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $menuIds = array_map('intval', $db->setQuery($query)->loadColumn());

        if ($menuIds === []) {
            return ['assignment' => 'none', 'pages' => []];
        }
        if (\in_array(0, $menuIds, true)) {
            return ['assignment' => 'all pages', 'pages' => []];
        }
        if (min($menuIds) < 0) {
            return ['assignment' => 'all pages except the listed', 'pages' => array_map('abs', $menuIds)];
        }

        return ['assignment' => 'only the listed pages', 'pages' => $menuIds];
    }

    /** @return array{assignment:int|string,assigned:int[],mode:string,menu_item_ids:int[]} */
    public static function currentMenuAssignment(ToolContext $context, int $id): array
    {
        $current = self::assignment($context, $id);
        $mode = match ($current['assignment']) {
            'all pages' => 'all',
            'none' => 'none',
            'only the listed pages' => 'only',
            'all pages except the listed' => 'except',
            default => 'none',
        };

        return [
            'assignment' => match ($mode) {
                'all' => 0,
                'only' => 1,
                'except' => -1,
                default => '-',
            },
            'assigned' => $current['pages'],
            'mode' => $mode,
            'menu_item_ids' => $current['pages'],
        ];
    }

    /**
     * Проверяет переданную привязку к пунктам меню и права `core.edit` на соответствующие типы меню.
     *
     * @return array{assignment:int|string,assigned:int[],mode:string,pages:int[]}|null
     */
    public static function parseMenuAssignment(mixed $value, ToolContext $context, bool $checkPermissions = true): ?array
    {
        if ($value === null) {
            return null;
        }
        if (!\is_array($value) || !isset($value['mode']) || !\is_string($value['mode'])) {
            throw ToolException::validation("Parameter 'menu_assignment' must be an object with a 'mode' field.");
        }

        $mode = $value['mode'];
        if (!\in_array($mode, ['all', 'none', 'only', 'except'], true)) {
            throw ToolException::validation("Parameter 'menu_assignment.mode' must be all, none, only, or except.");
        }

        $ids = $value['menu_item_ids'] ?? [];
        if (!\is_array($ids) || !array_is_list($ids) || \count($ids) > 100) {
            throw ToolException::validation("Parameter 'menu_assignment.menu_item_ids' must be an array of up to 100 menu item ids.");
        }
        foreach ($ids as $menuId) {
            if (!\is_int($menuId) || $menuId < 2) {
                throw ToolException::validation('Menu item ids must be integers greater than 1.');
            }
        }
        if (\count(array_unique($ids)) !== \count($ids)) {
            throw ToolException::validation('Duplicate menu item ids are not allowed.');
        }
        if (\in_array($mode, ['only', 'except'], true) && $ids === []) {
            throw ToolException::validation("Parameter 'menu_assignment.menu_item_ids' must not be empty for mode '$mode'.");
        }
        if (\in_array($mode, ['all', 'none'], true) && $ids !== []) {
            throw ToolException::validation("Parameter 'menu_assignment.menu_item_ids' must be empty for mode '$mode'.");
        }

        if ($ids !== []) {
            $context->app->getLanguage()->load('com_menus', JPATH_ADMINISTRATOR);
            foreach ($ids as $menuId) {
                $menu = new MenuTable($context->db);
                if (!$menu->load($menuId) || (int) $menu->client_id !== 0 || (string) $menu->menutype === '') {
                    throw ToolException::notFound("Site menu item $menuId not found.");
                }
                if ((int) $menu->published === -2) {
                    throw ToolException::validation("Menu item $menuId is in the trash.");
                }
                if ($checkPermissions) {
                    $query = $context->db->createQuery()
                        ->select($context->db->quoteName('id'))
                        ->from($context->db->quoteName('#__menu_types'))
                        ->where($context->db->quoteName('menutype') . ' = :menutype')
                        ->bind(':menutype', $menu->menutype);
                    $menuTypeId = (int) $context->db->setQuery($query)->loadResult();
                    if ($menuTypeId < 1) {
                        throw ToolException::notFound("Menu type for menu item $menuId not found.");
                    }
                    $context->requireCan('core.edit', 'com_menus.menu.' . $menuTypeId, 'assign module to menu item');
                }
            }
        }

        return [
            'assignment' => match ($mode) {
                'all' => 0,
                'none' => '-',
                'only' => 1,
                'except' => -1,
            },
            'assigned' => $ids,
            'mode' => $mode,
            'pages' => $ids,
        ];
    }

    /**
     * Разбирает массив слайдов из `params.slides` с сохранением порядка ключей.
     *
     * @return array<int, array{key: string, slide: array<string, mixed>}>
     */
    public static function extractSlides(array $params): array
    {
        $raw = $params['slides'] ?? [];
        if (\is_object($raw)) {
            $raw = get_object_vars($raw);
        }
        if (!\is_array($raw)) {
            return [];
        }

        $result = [];
        foreach ($raw as $key => $item) {
            if (\is_object($item)) {
                $item = get_object_vars($item);
            }
            if (!\is_array($item)) {
                continue;
            }
            $result[] = [
                'key' => (string) $key,
                'slide' => $item,
            ];
        }

        return $result;
    }

    /**
     * Переупаковывает слайды в ассоциативный объект Joomla Subform (`slides0`, `slides1`, ...).
     *
     * @param   array<int, array<string, mixed>>  $slides
     */
    public static function packSlides(array $slides): array
    {
        $packed = [];
        foreach (array_values($slides) as $idx => $slide) {
            $packed['slides' . $idx] = $slide;
        }

        return $packed;
    }

    /** Анализирует текст подзаголовка по логике `mod_dharma_slider/tmpl/default.php`. */
    public static function analyzeSubtitle(string $subtitle): array
    {
        $trimmed = trim($subtitle);
        if ($trimmed === '') {
            return ['mode' => 'empty', 'checklist_items' => []];
        }

        $lines = preg_split('/\R+/u', $trimmed) ?: [];
        $items = preg_grep('/^\h*•\h+\S/u', $lines);
        if (\count($lines) > 1 && \is_array($items) && \count($items) === \count($lines)) {
            $cleanItems = array_values(array_map(
                static fn (string $line): string => (string) preg_replace('/^\h*•\h+/u', '', $line),
                $items
            ));

            return ['mode' => 'checklist', 'checklist_items' => $cleanItems];
        }

        return [
            'mode' => str_contains($trimmed, "\n") || str_contains($trimmed, "\r") ? 'multiline' : 'text',
            'checklist_items' => [],
        ];
    }

    /** Нормализует сохранённый слайд в структуру ответа для `slider.get`. */
    public static function formatSlideForRead(array $raw, int $index, string $key, ToolContext $context): array
    {
        $title = (string) ($raw['title'] ?? '');
        $subtitle = str_replace(["\r\n", "\r"], "\n", (string) ($raw['subtitle'] ?? ''));
        $subAnalysis = self::analyzeSubtitle($subtitle);
        $imageRaw = (string) ($raw['image'] ?? '');
        $imageClean = $imageRaw !== '' ? trim((string) strtok((string) HTMLHelper::cleanImageURL($imageRaw)->url, '#')) : '';
        $imageExists = $imageClean !== '' && self::isExistingSiteImage($imageClean);

        $b1Text = trim((string) ($raw['button1_text'] ?? ''));
        $b1Url = trim((string) ($raw['button1_url'] ?? ''));
        $b2Text = trim((string) ($raw['button2_text'] ?? ''));
        $b2Url = trim((string) ($raw['button2_url'] ?? ''));

        return [
            'index' => $index,
            'position' => $index + 1,
            'key' => $key,
            'title' => $context->userContent($title),
            'title_color' => (string) ($raw['title_color'] ?? self::DEFAULT_TITLE_COLOR),
            'subtitle' => $context->userContent($subtitle),
            'subtitle_mode' => $subAnalysis['mode'],
            'checklist_items' => array_map(
                static fn (string $item): ?array => $context->userContent($item),
                $subAnalysis['checklist_items']
            ),
            'subtitle_color' => (string) ($raw['subtitle_color'] ?? self::DEFAULT_SUBTITLE_COLOR),
            'background' => (string) ($raw['background'] ?? self::DEFAULT_BACKGROUND),
            'image' => $imageRaw,
            'image_clean' => $imageClean,
            'image_exists' => $imageRaw === '' ? null : $imageExists,
            'text_shade' => (int) ($raw['text_shade'] ?? 1) === 1,
            'text_shade_color' => ($raw['text_shade_color'] ?? null) === 'dark'
                ? '#102246'
                : (string) ($raw['text_shade_color'] ?? self::DEFAULT_SHADE_COLOR),
            'text_shade_transparency' => max(0, min(100, (int) ($raw['text_shade_transparency'] ?? self::DEFAULT_SHADE_TRANSPARENCY))),
            'button1_active' => $b1Text !== '' && self::isValidSliderUrl($b1Url),
            'button1_text' => $context->userContent($b1Text),
            'button1_url' => $b1Url,
            'button1_class' => (string) ($raw['button1_class'] ?? self::DEFAULT_BUTTON1_CLASS_FALLBACK),
            'button1_icon' => (string) ($raw['button1_icon'] ?? ''),
            'button1_target' => (string) ($raw['button1_target'] ?? 'same'),
            'button2_active' => $b2Text !== '' && self::isValidSliderUrl($b2Url),
            'button2_text' => $context->userContent($b2Text),
            'button2_url' => $b2Url,
            'button2_class' => (string) ($raw['button2_class'] ?? self::DEFAULT_BUTTON2_CLASS_FALLBACK),
            'button2_icon' => (string) ($raw['button2_icon'] ?? ''),
            'button2_target' => (string) ($raw['button2_target'] ?? 'same'),
        ];
    }

    private const DEFAULT_BUTTON1_CLASS_FALLBACK = 'dharma-slider__button';
    private const DEFAULT_BUTTON2_CLASS_FALLBACK = 'dharma-slider__button dharma-slider__button--secondary';

    /** Проверяет и собирает массив слайда для сохранения в `params.slides`. */
    public static function normalizeSlideForSave(
        array $input,
        array $buttonDefaults,
        ?array $existing = null,
        bool $validateImage = true
    ): array {
        $base = $existing ?? [
            'title' => '',
            'title_color' => self::DEFAULT_TITLE_COLOR,
            'subtitle' => '',
            'subtitle_color' => self::DEFAULT_SUBTITLE_COLOR,
            'background' => self::DEFAULT_BACKGROUND,
            'image' => '',
            'text_shade' => 1,
            'text_shade_color' => self::DEFAULT_SHADE_COLOR,
            'text_shade_transparency' => self::DEFAULT_SHADE_TRANSPARENCY,
            'button1_text' => '',
            'button1_class' => $buttonDefaults['button1_class'],
            'button1_icon' => '',
            'button1_url' => '',
            'button1_target' => 'same',
            'button2_text' => '',
            'button2_class' => $buttonDefaults['button2_class'],
            'button2_icon' => '',
            'button2_url' => '',
            'button2_target' => 'same',
        ];

        // Нормализуем устаревшее строковое значение text_shade_color: dark -> #102246.
        if (($base['text_shade_color'] ?? null) === 'dark') {
            $base['text_shade_color'] = '#102246';
        }

        if (\array_key_exists('subtitle', $input) && \array_key_exists('checklist_items', $input)) {
            throw ToolException::validation("Pass either 'subtitle' or 'checklist_items', not both.");
        }

        foreach (['title', 'button1_text', 'button2_text'] as $textKey) {
            if (\array_key_exists($textKey, $input)) {
                if (!\is_string($input[$textKey])) {
                    throw ToolException::validation("Slide field '$textKey' must be a string.");
                }
                $base[$textKey] = trim($input[$textKey]);
            }
        }

        if (\array_key_exists('subtitle', $input)) {
            if (!\is_string($input['subtitle'])) {
                throw ToolException::validation("Slide field 'subtitle' must be a string.");
            }
            $base['subtitle'] = str_replace(["\r\n", "\r"], "\n", $input['subtitle']);
        } elseif (\array_key_exists('checklist_items', $input)) {
            $base['subtitle'] = self::formatChecklist($input['checklist_items']);
        }

        foreach (['title_color', 'subtitle_color', 'background', 'text_shade_color'] as $colorKey) {
            if (\array_key_exists($colorKey, $input)) {
                $base[$colorKey] = self::validateHexColor($input[$colorKey], $colorKey);
            }
        }

        if (\array_key_exists('text_shade', $input)) {
            $base['text_shade'] = self::parseBoolToInt($input['text_shade'], 'text_shade');
        }

        if (\array_key_exists('text_shade_transparency', $input)) {
            $val = $input['text_shade_transparency'];
            if (!\is_int($val) || $val < 0 || $val > 100) {
                throw ToolException::validation("Slide field 'text_shade_transparency' must be an integer between 0 and 100.");
            }
            $base['text_shade_transparency'] = $val;
        }

        if (\array_key_exists('image', $input)) {
            if (!\is_string($input['image'])) {
                throw ToolException::validation("Slide field 'image' must be a string.");
            }
            $base['image'] = ImageStore::existingPath($input['image']);
        } elseif ($validateImage && !empty($base['image'])) {
            ImageStore::existingPath((string) $base['image']);
        }

        foreach ([1, 2] as $n) {
            $p = 'button' . $n . '_';
            if (\array_key_exists($p . 'url', $input)) {
                $base[$p . 'url'] = self::validateSlideUrl($input[$p . 'url'], $p . 'url');
            }
            foreach (['class', 'icon'] as $attr) {
                $key = $p . $attr;
                if (\array_key_exists($key, $input)) {
                    $base[$key] = self::validateClassTokens($input[$key], $key);
                }
            }
            if (\array_key_exists($p . 'target', $input)) {
                $t = $input[$p . 'target'];
                if (!\in_array($t, ['same', 'new'], true)) {
                    throw ToolException::validation("Slide field '{$p}target' must be 'same' or 'new'.");
                }
                $base[$p . 'target'] = $t;
            }
            if (trim((string) ($base[$p . 'text'] ?? '')) !== '') {
                $url = trim((string) ($base[$p . 'url'] ?? ''));
                if ($url === '' || !self::isValidSliderUrl($url)) {
                    throw ToolException::validation("Slide field '{$p}url' must be a valid URL when '{$p}text' is non-empty.");
                }
            }
        }

        return $base;
    }

    /** Преобразует массив строк в формат чек-листа `mod_dharma_slider` (`• пункт\n• пункт`). */
    private static function formatChecklist(mixed $items): string
    {
        if (!\is_array($items) || !array_is_list($items)) {
            throw ToolException::validation("Slide field 'checklist_items' must be an array of strings.");
        }

        $clean = [];
        foreach ($items as $idx => $item) {
            if (!\is_string($item)) {
                throw ToolException::validation("checklist_items[$idx] must be a string.");
            }
            if (preg_match('/[\r\n]/', $item)) {
                throw ToolException::validation("checklist_items[$idx] must be a single line without line breaks.");
            }
            $text = trim((string) preg_replace('/^\h*•\h*/u', '', trim($item)));
            if ($text !== '') {
                $clean[] = '• ' . $text;
            }
        }

        if (\count($clean) < 2) {
            throw ToolException::validation("Slide field 'checklist_items' requires at least 2 non-empty lines (otherwise pass 'subtitle').");
        }

        return implode("\n", $clean);
    }

    public static function validateHexColor(mixed $value, string $field): string
    {
        if (!\is_string($value) || preg_match('/^#[0-9a-f]{6}$/iD', trim($value)) !== 1) {
            throw ToolException::validation("Parameter '$field' must be a 6-digit hex color like #102246.");
        }

        return strtolower(trim($value));
    }

    public static function parseBoolToInt(mixed $value, string $field): int
    {
        if (\is_bool($value)) {
            return $value ? 1 : 0;
        }
        if ($value === 0 || $value === 1 || $value === '0' || $value === '1') {
            return (int) $value;
        }

        throw ToolException::validation("Parameter '$field' must be a boolean (or 0/1).");
    }

    public static function validateSlideUrl(mixed $value, string $field): string
    {
        if (!\is_string($value)) {
            throw ToolException::validation("Slide field '$field' must be a string.");
        }
        $url = trim($value);
        if ($url === '') {
            return '';
        }
        if (mb_strlen($url) > 1000 || !self::isValidSliderUrl($url)) {
            throw ToolException::validation("Slide field '$field' must be a safe relative path or an http(s), tel, or mailto URL without spaces.");
        }

        return $url;
    }

    /** Проверка URL, совпадающая с `$validUrl` в `mod_dharma_slider/tmpl/default.php`. */
    public static function isValidSliderUrl(string $url): bool
    {
        $url = trim($url);

        return $url !== ''
            && preg_match('/[\x00-\x20]/', $url) !== 1
            && (preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $m) !== 1 || \in_array(strtolower($m[1]), ['http', 'https', 'tel', 'mailto'], true));
    }

    public static function validateClassTokens(mixed $value, string $field): string
    {
        if (!\is_string($value)) {
            throw ToolException::validation("Slide field '$field' must be a string.");
        }
        $clean = preg_replace('/\s+/', ' ', trim($value)) ?? '';
        if (mb_strlen($clean) > 120 || preg_match('/^[A-Za-z0-9_\- ]*$/D', $clean) !== 1) {
            throw ToolException::validation("Slide field '$field' may only contain letters, digits, spaces, hyphens and underscores (max 120 characters).");
        }

        return $clean;
    }

    private static function isExistingSiteImage(string $path): bool
    {
        $real = realpath(JPATH_ROOT . '/' . ltrim($path, '/'));
        $root = realpath(JPATH_ROOT . '/images');

        return $real !== false && $root !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR) && is_file($real);
    }

    /** Сохраняет изменения модуля `mod_dharma_slider` через штатную `ModuleModel` с сохранением меню-привязки. */
    public static function saveModule(ToolContext $context, int $id, array $changes, ?array $requestedAssignment = null): void
    {
        $context->app->getLanguage()->load('com_modules', JPATH_ADMINISTRATOR);

        $table = new ModuleTable($context->db);
        if (!$table->load($id) || (int) $table->client_id !== 0) {
            throw ToolException::notFound("Site module $id not found.");
        }

        $assignment = $requestedAssignment ?? self::currentMenuAssignment($context, $id);
        $saveData = [
            'id' => $id,
            'title' => (string) $table->title,
            'note' => (string) $table->note,
            'module' => (string) $table->module,
            'client_id' => (int) $table->client_id,
            'position' => (string) $table->position,
            'published' => (int) $table->published,
            'access' => (int) $table->access,
            'showtitle' => (int) $table->showtitle,
            'language' => (string) $table->language,
            'ordering' => (int) $table->ordering,
            'content' => (string) $table->content,
            'params' => (new Registry((string) $table->params))->toArray(),
            'assignment' => $assignment['assignment'],
            'assigned' => $assignment['assigned'],
        ];

        $saveData = array_merge($saveData, $changes);

        $model = $context->model('com_modules', 'Module');
        if (!$model->save($saveData)) {
            $err = method_exists($model, 'getError') ? $model->getError() : null;
            throw ToolException::validation('Joomla could not save the slider module' . ($err ? ': ' . strip_tags((string) $err) : '.'));
        }

        self::cleanCaches($requestedAssignment !== null);
    }

    public static function cleanCaches(bool $cleanMenus = false): void
    {
        $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class);
        foreach (['_system', 'com_modules'] as $group) {
            $cache->createCacheController('callback', ['defaultgroup' => $group])->clean();
        }
        if ($cleanMenus) {
            $cache->createCacheController('callback', ['defaultgroup' => 'com_menus'])->clean();
        }
    }

    /**
     * Определяет установленную версию `mod_dharma_slider`, активный шаблон, оверрайды и дефолты классов кнопок.
     *
     * @return array<string, mixed>
     */
    public static function detectEnvironment(DatabaseInterface $db): array
    {
        $type = 'module';
        $element = self::MODULE_NAME;
        $extQuery = $db->createQuery()
            ->select($db->quoteName(['enabled', 'manifest_cache']))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('element') . ' = :element')
            ->bind(':type', $type, ParameterType::STRING)
            ->bind(':element', $element, ParameterType::STRING);
        $ext = $db->setQuery($extQuery)->loadObject();

        $manifest = new Registry((string) ($ext->manifest_cache ?? '{}'));
        $version = (string) $manifest->get('version', 'unknown');

        $tplQuery = $db->createQuery()
            ->select($db->quoteName('template'))
            ->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->where($db->quoteName('home') . ' = 1');
        $activeTemplate = (string) ($db->setQuery($tplQuery)->loadResult() ?: 'cassiopeia');

        $layouts = ['_:default'];
        $overrideFile = JPATH_SITE . '/templates/' . $activeTemplate . '/html/' . self::MODULE_NAME . '/default.php';
        $hasOverride = is_file($overrideFile);
        $overrideDir = JPATH_SITE . '/templates/' . $activeTemplate . '/html/' . self::MODULE_NAME;
        if (is_dir($overrideDir)) {
            foreach (glob($overrideDir . '/*.php') ?: [] as $file) {
                $name = basename($file, '.php');
                if ($name === 'default') {
                    continue;
                }
                $layouts[] = $activeTemplate . ':' . $name;
            }
        }

        $buttonDefaults = [
            'button1_class' => self::DEFAULT_BUTTON1_CLASS_FALLBACK,
            'button2_class' => self::DEFAULT_BUTTON2_CLASS_FALLBACK,
        ];
        if ($hasOverride) {
            $overrideSrc = (string) @file_get_contents($overrideFile);
            if (preg_match("/\\\$number\s*===\s*1\s*\?\s*'([^']+)'\s*:\s*'([^']+)'/", $overrideSrc, $m)) {
                $buttonDefaults = ['button1_class' => $m[1], 'button2_class' => $m[2]];
            }
        }

        // Позиции шаблона (для slider.info без необходимости content:read).
        $positions = [];
        $xmlFile = JPATH_SITE . '/templates/' . $activeTemplate . '/templateDetails.xml';
        if (is_file($xmlFile)) {
            $xml = @simplexml_load_file($xmlFile);
            if ($xml && isset($xml->positions->position)) {
                foreach ($xml->positions->position as $pos) {
                    $val = trim((string) $pos);
                    if ($val !== '') {
                        $positions[] = $val;
                    }
                }
            }
        }

        return [
            'module_version' => $version,
            'module_enabled' => $ext ? (int) $ext->enabled === 1 : false,
            'active_template' => $activeTemplate,
            'has_template_override' => $hasOverride,
            'available_layouts' => $layouts,
            'button_defaults' => $buttonDefaults,
            'template_positions' => $positions,
        ];
    }
}
