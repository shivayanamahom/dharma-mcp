<?php
declare(strict_types=1);

namespace Dharma\Component\DharmaMcp\Site\Support;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

final class RateLimiter
{
    public function __construct(private readonly DatabaseInterface $db) {}

    /** Резервирует весь пакет до выполнения. Параллельные запросы делят один счётчик. */
    public function reserve(string $bucket, int $limit, int $cost = 1): bool
    {
        if ($limit <= 0) {
            return true;
        }
        if ($cost > $limit) {
            return false;
        }

        $minute = intdiv(time(), 60);
        $key = hash('sha256', $bucket);
        $table = $this->db->quoteName('#__dharma_mcp_rate');
        $this->db->setQuery('INSERT IGNORE INTO ' . $table . ' (bucket, minute, hits) VALUES ('
            . $this->db->quote($key) . ', ' . $minute . ', 0)')->execute();

        $remaining = $limit - $cost;
        $update = $this->db->createQuery()
            ->update($table)
            ->set('hits = hits + :cost')
            ->where('bucket = :bucket')
            ->where('minute = :minute')
            ->where('hits <= :remaining')
            ->bind(':cost', $cost, ParameterType::INTEGER)
            ->bind(':bucket', $key)
            ->bind(':minute', $minute, ParameterType::INTEGER)
            ->bind(':remaining', $remaining, ParameterType::INTEGER);
        $this->db->setQuery($update)->execute();

        return $this->db->getAffectedRows() === 1;
    }

    public function purge(): void
    {
        $before = intdiv(time(), 60) - 2;
        $this->db->setQuery('DELETE FROM ' . $this->db->quoteName('#__dharma_mcp_rate')
            . ' WHERE minute < ' . $before . ' ORDER BY minute LIMIT 500')->execute();
    }
}
