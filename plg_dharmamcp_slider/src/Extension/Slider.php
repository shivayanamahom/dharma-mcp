<?php

/**
 * Dharma MCP — набор «slider».
 *
 * @package    plg_dharmamcp_slider
 * @copyright  (C) 2026 Dharma. Все права защищены.
 * @license    GNU General Public License версии 2 или новее; см. LICENSE.txt
 */

declare(strict_types=1);

namespace Dharma\Plugin\DharmaMcp\Slider\Extension;

\defined('_JEXEC') or die;

use Dharma\Component\DharmaMcp\Site\Event\RegisterToolsEvent;
use Dharma\Component\DharmaMcp\Site\Tool\ToolInterface;
use Dharma\Plugin\DharmaMcp\Slider\Support\SliderHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\SubscriberInterface;

/**
 * Регистрирует в Dharma MCP все инструменты из src/Tool/*Tool.php при наличии включённого модуля mod_dharma_slider.
 * Отключение плагина в менеджере плагинов полностью убирает набор.
 */
final class Slider extends CMSPlugin implements SubscriberInterface
{
    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return ['onDharmaMcpRegisterTools' => 'onRegisterTools'];
    }

    public function onRegisterTools(RegisterToolsEvent $event): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        if (!SliderHelper::isModuleAvailable($db)) {
            return;
        }

        foreach (glob(\dirname(__DIR__) . '/Tool/*Tool.php') ?: [] as $file) {
            $class = 'Dharma\\Plugin\\DharmaMcp\\Slider\\Tool\\' . basename($file, '.php');
            if (!class_exists($class) || !is_subclass_of($class, ToolInterface::class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }
            $event->register(new $class());
        }
    }
}
