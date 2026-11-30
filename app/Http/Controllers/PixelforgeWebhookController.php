<?php

namespace App\Http\Controllers;

use App\Webhooks\RecordWebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

class PixelforgeWebhookController extends Controller
{
    public function __invoke(Request $request, RecordWebhookEvent $record): Response
    {
        $event = json_decode($request->getContent());
        if (! is_object($event)) {
            abort(400);
        }
        $event = get_object_vars($event);
        if (! isset($event['id'], $event['type'])
            || ! is_string($event['id']) || $event['id'] === '' || strlen($event['id']) > 64
            || ! is_string($event['type']) || $event['type'] === '' || strlen($event['type']) > 48) {
            abort(400);
        }
        if ($event['type'] === 'ping') {
            return response('', 200);
        }
        if (! isset($event['data']) || ! is_object($event['data']) || ! isset($event['data']->object) || ! is_object($event['data']->object)) {
            abort(400);
        }
        $attempt = filter_var($request->header('Pixelforge-Delivery-Attempt', '1'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 2147483647],
        ]);
        try {
            $record($event, $attempt === false ? 1 : $attempt);
        } catch (Throwable) {
            Log::error('Could not record Pixelforge webhook.', ['event_id' => $event['id']]);

            return response('', 500);
        }

        return response('', 200);
    }
}
