<?php
declare(strict_types=1);

namespace Dharma\Component\DharmaMcp\Site\Protocol;

\defined('_JEXEC') or die;

final class JsonRpcRequest
{
    public function __construct(
        public readonly string|int|null $id,
        public readonly string $method,
        public readonly array $params = []
    ) {}

    public function isNotification(): bool
    {
        return $this->id === null;
    }

    public static function fromRaw(string $raw): self
    {
        $data = json_decode($raw);
        $id = $data->id ?? null;
        if (!$data instanceof \stdClass || ($data->jsonrpc ?? '') !== '2.0'
            || !is_string($data->method ?? null) || $data->method === ''
            || ($id !== null && !is_string($id) && !is_int($id))) {
            throw new \InvalidArgumentException('Invalid JSON-RPC 2.0 payload', JsonRpcError::INVALID_REQUEST);
        }

        $params = json_decode($raw, true)['params'] ?? [];
        if (!is_array($params)) {
            throw new \InvalidArgumentException('Invalid JSON-RPC parameters', JsonRpcError::INVALID_REQUEST);
        }

        return new self($id, $data->method, $params);
    }
}
