<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemLog extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id',
        'branch_id',
        'action',
        'entity_type',
        'entity_id',
        'changes',
        'ip_address',
        'user_agent',
        'severity',
        'message',
    ];

    protected $casts = [
        'changes' => 'array',
        'created_at' => 'datetime',
    ];

    public $timestamps = false;

    /**
     * Severity levels
     */
    const SEVERITY_INFO = 'info';

    const SEVERITY_WARNING = 'warning';

    const SEVERITY_ERROR = 'error';

    const SEVERITY_CRITICAL = 'critical';

    /**
     * Get the user who performed the action
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the branch this log entry belongs to
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Log an info message
     */
    public static function info(string $action, string $message, array $context = []): void
    {
        self::log(self::SEVERITY_INFO, $action, $message, $context);
    }

    /**
     * Log a warning message
     */
    public static function warning(string $action, string $message, array $context = []): void
    {
        self::log(self::SEVERITY_WARNING, $action, $message, $context);
    }

    /**
     * Log an error message
     */
    public static function error(string $action, string $message, array $context = []): void
    {
        self::log(self::SEVERITY_ERROR, $action, $message, $context);
    }

    /**
     * Log a critical message
     */
    public static function critical(string $action, string $message, array $context = []): void
    {
        self::log(self::SEVERITY_CRITICAL, $action, $message, $context);
    }

    /**
     * General logging method
     */
    public static function log(string $severity, string $action, string $message, array $context = []): void
    {
        $user = auth()->user();

        self::create([
            'user_id' => $user?->id,
            'branch_id' => $user?->branch_id,
            'action' => $action,
            'entity_type' => $context['entity_type'] ?? null,
            'entity_id' => $context['entity_id'] ?? null,
            'changes' => $context['changes'] ?? null,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'severity' => $severity,
            'message' => $message,
            'created_at' => now(),
        ]);
    }

    /**
     * Log system event
     */
    public static function logEvent(string $action, string $message, ?string $entityType = null, ?string $entityId = null): void
    {
        self::info($action, $message, [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
        ]);
    }

    /**
     * Log authentication event
     */
    public static function logAuth(string $action, string $userId, bool $success): void
    {
        $message = $success ?
            "User authentication successful: $action" :
            "User authentication failed: $action";

        self::create([
            'user_id' => $success ? $userId : null,
            'action' => "auth.$action",
            'severity' => $success ? self::SEVERITY_INFO : self::SEVERITY_WARNING,
            'message' => $message,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'created_at' => now(),
        ]);
    }

    /**
     * Get severity badge color
     */
    public function getSeverityColor(): string
    {
        return match ($this->severity) {
            self::SEVERITY_INFO => 'blue',
            self::SEVERITY_WARNING => 'yellow',
            self::SEVERITY_ERROR => 'red',
            self::SEVERITY_CRITICAL => 'purple',
            default => 'gray',
        };
    }

    /**
     * Check if log is error or critical
     */
    public function isError(): bool
    {
        return in_array($this->severity, [self::SEVERITY_ERROR, self::SEVERITY_CRITICAL]);
    }
}
