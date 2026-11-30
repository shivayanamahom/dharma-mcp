<?php

/**
 * Dharma MCP — набор «Система».
 *
 * @package    plg_dharmamcp_system
 * @copyright  (C) 2026 Dharma. Все права защищены.
 * @license    GNU General Public License версии 2 или новее; см. LICENSE.txt
 */

declare(strict_types=1);

namespace Dharma\Plugin\DharmaMcp\System\Tool;

\defined('_JEXEC') or die;

use Dharma\Component\DharmaMcp\Site\Tool\AbstractTool;
use Dharma\Component\DharmaMcp\Site\Tool\ToolContext;

/**
 * Основа системных инструментов. Все они доступны только Суперпользователю Joomla и только токенам
 * с областью system:*; набор по умолчанию выключен в менеджере плагинов.
 */
abstract class AbstractSystemTool extends AbstractTool
{
    /** Параметры конфигурации, которые можно ЧИТАТЬ (секреты — пароли, ключи, доступы к БД и почте — исключены). */
    protected const READABLE_CONFIG = [
        'sitename', 'offline', 'offline_message', 'display_offline_message', 'access', 'list_limit', 'caching', 'cachetime',
        'cache_handler', 'gzip', 'sef', 'sef_rewrite', 'sef_suffix', 'unicodeslugs', 'lifetime', 'session_handler', 'debug',
        'error_reporting', 'force_ssl', 'MetaDesc', 'MetaKeys', 'MetaAuthor', 'MetaVersion', 'robots', 'offset', 'mailonline',
        'mailer', 'mailfrom', 'fromname', 'tmp_path', 'log_path', 'live_site', 'helpurl',
    ];

    /** Параметры, которые можно ИЗМЕНЯТЬ (подмножество читаемых). Значение — допустимые варианты или тип. */
    protected const WRITABLE_CONFIG = [
        'sitename' => 'string',
        'offline' => ['0', '1'],
        'offline_message' => 'string',
        'display_offline_message' => ['0', '1', '2'],
        'MetaDesc' => 'string',
        'MetaKeys' => 'string',
        'MetaAuthor' => ['0', '1'],
        'list_limit' => 'int',
        'caching' => ['0', '1', '2'],
        'cachetime' => 'int',
        'lifetime' => 'int',
    ];

    /** Таблицы, закрытые всегда (без префикса). */
    private const ALWAYS_DENIED = ['users', 'user_keys', 'user_profiles', 'session', 'user_mfa', 'webauthn_credentials', 'privacy_requests',
        'privacy_consents', 'user_notes', 'messages', 'extensions',
        'dharmashop_shipping_methods', 'dharmashop_payment_methods', 'radicalmart_shipping_methods', 'radicalmart_payment_methods'];

    /** Таблицы с данными покупателей: закрыты, пока персональные данные не разрешены. */
    private const PII_TABLES = ['dharmashop_customers', 'dharmashop_orders', 'dharmashop_order_items', 'dharmashop_order_history', 'dharmashop_order_adjustments',
        'dharmashop_carts', 'dharmashop_cart_items', 'dharmashop_notifications', 'dharmashop_payments', 'dharmashop_favorites', 'dharmashop_favorite_items',
        'contact_details', 'contact_details_ucm', 'action_logs',
        'radicalmart_orders', 'radicalmart_carts', 'radicalmart_customers', 'radicalmart_users_phones',
        'dharmaclinic_certificate_orders', 'dharmaclinic_lead_deliveries', 'dharmaclinic_lead_log', 'dharmaclinic_leads',
        'dharmaclinic_questions', 'dharmaclinic_review_contacts', 'dharmaclinic_review_log', 'dharmaclinic_reviews',
        'dharmasanatorium_lead_deliveries', 'dharmasanatorium_lead_log', 'dharmasanatorium_leads',
        'dharmasanatorium_questions', 'dharmasanatorium_review_contacts', 'dharmasanatorium_review_log', 'dharmasanatorium_reviews'];

    protected static function tableDenied(string $name, ToolContext $context): bool
    {
        $name = strtolower($name);

        return str_starts_with($name, 'dharma_mcp_')
            || in_array($name, self::ALWAYS_DENIED, true)
            || (!$context->piiAllowed() && in_array($name, self::PII_TABLES, true));
    }

    public function getPack(): string
    {
        return 'system';
    }

    /** Системные инструменты — только для Суперпользователя. */
    protected function admin(ToolContext $context): void
    {
        $context->requireSuperUser();
    }
}
