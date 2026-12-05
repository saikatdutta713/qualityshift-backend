<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuditLogService
{
    /**
     * Sensitive keys that must NEVER be stored in audit logs.
     */
    protected const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'token',
        'remember_token',
        'secret',
        'api_token',
        'auth_token',
    ];

    /**
     * Record an audit log entry.
     *
     * @param string $action
     * @param Model|null $auditable
     * @param array<string, mixed> $metadata
     * @param int|null $userId
     * @param Request|null $request
     * @return AuditLog
     */
    public static function log(
        string $action,
        ?Model $auditable = null,
        array $metadata = [],
        ?int $userId = null,
        ?Request $request = null
    ): AuditLog {
        $actorId = $userId ?? Auth::id();
        $req = $request ?? (app()->bound('request') ? request() : null);

        $cleanMetadata = self::sanitizeMetadata($metadata);

        return AuditLog::create([
            'user_id' => $actorId,
            'action' => $action,
            'auditable_type' => $auditable ? get_class($auditable) : null,
            'auditable_id' => $auditable?->getKey(),
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent(),
            'metadata' => empty($cleanMetadata) ? null : $cleanMetadata,
            'created_at' => now(),
        ]);
    }

    /**
     * Recursively strip sensitive keys from metadata.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected static function sanitizeMetadata(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);
            if (in_array($lowerKey, self::SENSITIVE_KEYS, true)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = self::sanitizeMetadata($value);
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }
}
