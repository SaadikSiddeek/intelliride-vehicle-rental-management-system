<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkspacePreferenceController extends Controller
{
    public function show(Request $request)
    {
        $saved = DB::table('workspace_preferences_tb')->where('user_id', $request->user()->ID)->first();

        return response()->json(['data' => [
            'calculator' => $saved ? (bool) $saved->calculator : true,
            'chatbot' => $saved ? (bool) $saved->chatbot : false,
            'agent' => (bool) ($saved?->agent ?? false),
        ]])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request)
    {
        $values = $request->validate(['calculator' => ['sometimes', 'required', 'boolean'], 'chatbot' => ['sometimes', 'required', 'boolean'], 'agent' => ['sometimes', 'required', 'boolean']]);
        if ($values) {
            $now = now();
            DB::table('workspace_preferences_tb')->upsert(
                [['user_id' => $request->user()->ID, ...$values, 'created_at' => $now, 'updated_at' => $now]],
                ['user_id'],
                [...array_keys($values), 'updated_at'],
            );
        }

        return $this->show($request);
    }
}
