<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Models\NotificationPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Preferensi notifikasi wali (milik akun yang login saja).
 *
 * GET /api/mobile/v1/notification-preferences
 * PUT /api/mobile/v1/notification-preferences {topics: {pengumuman: bool, ...}, whatsapp_enabled?, push_enabled?, email_enabled?}
 */
class NotificationPreferenceController extends Controller
{
    private const CHANNELS = ['email_enabled', 'whatsapp_enabled', 'push_enabled'];

    public function show(Request $request): JsonResponse
    {
        return $this->respond(NotificationPreference::forUser($request->user()));
    }

    public function update(Request $request): JsonResponse
    {
        $rules = ['topics' => ['sometimes', 'array']];
        foreach (NotificationPreference::TOPICS as $topic) {
            $rules["topics.$topic"] = ['sometimes', 'boolean'];
        }
        foreach (self::CHANNELS as $channel) {
            $rules[$channel] = ['sometimes', 'boolean'];
        }
        $validated = $request->validate($rules);

        return DB::transaction(function () use ($request, $validated) {
            $user = $request->user();
            $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $prefs = NotificationPreference::forUser($request->user());
            $changes = [];

            if (isset($validated['topics'])) {
                $topics = $prefs->topicMap();
                foreach (NotificationPreference::TOPICS as $topic) {
                    if (array_key_exists($topic, $validated['topics'])) {
                        $topics[$topic] = (bool) $validated['topics'][$topic];
                    }
                }
                $changes['topics'] = $topics;
            }
            foreach (self::CHANNELS as $channel) {
                if (array_key_exists($channel, $validated)) {
                    $changes[$channel] = (bool) $validated[$channel];
                }
            }

            if ($changes !== []) {
                $prefs->update($changes);
            }

            return $this->respond($prefs->refresh());
        }, 3);
    }

    private function respond(NotificationPreference $prefs): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'topics' => $prefs->topicMap(),
                'email_enabled' => (bool) $prefs->email_enabled,
                'whatsapp_enabled' => (bool) $prefs->whatsapp_enabled,
                'push_enabled' => (bool) $prefs->push_enabled,
            ],
        ]);
    }
}
