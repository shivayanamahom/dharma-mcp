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
use Dharma\Component\DharmaMcp\Site\Tool\ImageStore;
use Dharma\Component\DharmaMcp\Site\Tool\ToolContext;

/**
 * Загрузка изображения для слайда в images/dharma-mcp/slider с проверкой типа, размера и PHP-кода.
 */
final class SliderImageUploadTool extends AbstractSliderTool
{
    public function getName(): string
    {
        return 'slider.image_upload';
    }

    public function getTitle(): string
    {
        return 'Upload a slider image';
    }

    public function getDescription(): string
    {
        return 'Uploads one image (jpg, png or webp, up to 10 MB) into images/dharma-mcp/slider, either from a public https address ("url") or from base64 text ("base64"). Returns "path" (e.g. images/dharma-mcp/slider/2026/ab12cd34-slide.webp). Pass that path into "image" when adding or updating a slide. The file is not shown on the site until attached to a slide.';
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
        return self::schema(ImageStore::inputProperties());
    }

    public function preview(array $arguments, ToolContext $context): ?array
    {
        return [
            'action' => 'Upload a slider image',
            'source' => ImageStore::previewSource($arguments),
            'folder' => 'images/dharma-mcp/slider',
        ];
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        self::requireAvailable($context);
        $context->requireCan('core.create', 'com_media', 'upload slider images');

        return ImageStore::upload($arguments, 'slider');
    }
}
