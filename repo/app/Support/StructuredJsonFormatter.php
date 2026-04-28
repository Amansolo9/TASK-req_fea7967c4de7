<?php

namespace App\Support;

use Monolog\Formatter\JsonFormatter;
use Monolog\LogRecord;

class StructuredJsonFormatter extends JsonFormatter
{
    public function format(LogRecord $record): string
    {
        $masker = app(FieldMasker::class);
        $context = $masker->maskArray((array) $record->context);
        $extra = $masker->maskArray((array) $record->extra);

        $payload = [
            'ts' => $record->datetime->format('Y-m-d\TH:i:s.uP'),
            'level' => $record->level->getName(),
            'message' => $record->message,
            'request_id' => RequestContext::requestId(),
            'channel' => $record->channel,
            'context' => $context,
            'extra' => $extra,
        ];
        return json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
    }
}
