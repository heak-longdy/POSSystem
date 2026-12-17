<?php

namespace App\Models;

use App\Support\AppSettingOption;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

class AppSetting extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_ACTIVE = 1;
    public const STATUS_DISABLED = 2;

    protected $table = 'app_settings';

    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
    ];

    protected $fillable = [
        'key',
        'value',
        'status',
        'user_id',
    ];

    protected $casts = [
        'status'  => 'integer',
        'user_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $setting): void {
            if ($setting->status === null) {
                $setting->status = self::STATUS_ACTIVE;
            }

            if ($setting->user_id === null && auth()->check()) {
                $setting->user_id = auth()->id();
            }
        });

        static::saving(function (self $setting): void {
            $setting->key = trim((string) $setting->key);

            if ($setting->key === '') {
                throw new InvalidArgumentException('AppSetting key cannot be empty.');
            }
        });
    }

    public function setKeyAttribute(?string $value): void
    {
        $this->attributes['key'] = trim((string) $value);
    }

    public function setValueAttribute(mixed $value): void
    {
        $this->attributes['value'] = static::normalizeValueForStorage($value);
    }

    /**
     * User who created or last updated this setting.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeDisabled(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_DISABLED);
    }

    public function scopeForKey(Builder $query, string $key): Builder
    {
        return $query->where('key', trim($key));
    }

    public function scopeForKeys(Builder $query, array $keys): Builder
    {
        $normalized = static::normalizeKeys($keys);

        if ($normalized === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('key', $normalized);
    }

    public function isActive(): bool
    {
        return (int) $this->status === self::STATUS_ACTIVE && !$this->trashed();
    }

    public function isDisabled(): bool
    {
        return (int) $this->status === self::STATUS_DISABLED;
    }

    /**
     * Retrieve an active configuration value by key, or fall back to default.
     */
    public static function getValue(string $key, mixed $default = null): mixed
    {
        $normalizedKey = trim($key);
        if ($normalizedKey === '') {
            return $default;
        }

        $setting = static::active()
            ->where('key', $normalizedKey)
            ->first(['id', 'key', 'value', 'status']);

        if (!$setting || $setting->value === null) {
            return $default;
        }

        return $setting->value;
    }

    /**
     * Create or update a configuration entry by key (restoring if soft-deleted).
     */
    public static function setValue(
        string $key,
        mixed $value,
        ?int $userId = null,
        int $status = self::STATUS_ACTIVE
    ): self {
        $normalizedKey = trim($key);
        if ($normalizedKey === '') {
            throw new InvalidArgumentException('AppSetting key cannot be empty.');
        }

        if (!in_array($status, [self::STATUS_ACTIVE, self::STATUS_DISABLED], true)) {
            throw new InvalidArgumentException("Invalid AppSetting status [{$status}].");
        }

        $setting = static::withTrashed()->where('key', $normalizedKey)->first();

        if ($setting) {
            $setting->value = $value;
            $setting->status = $status;

            if ($userId !== null) {
                $setting->user_id = $userId;
            } elseif (auth()->check()) {
                $setting->user_id = auth()->id();
            }

            if ($setting->trashed()) {
                $setting->restore();
            } else {
                $setting->save();
            }

            return $setting;
        }

        return static::create([
            'key'     => $normalizedKey,
            'value'   => $value,
            'status'  => $status,
            'user_id' => $userId ?? (auth()->check() ? auth()->id() : null),
        ]);
    }

    public static function getString(string $key, ?string $default = null): ?string
    {
        $value = static::getValue($key);

        return $value === null ? $default : (string) $value;
    }

    public static function getInt(string $key, ?int $default = null): ?int
    {
        $trimmed = static::getTrimmedValue($key);
        if ($trimmed === null || !preg_match('/^[+-]?\d+$/', $trimmed)) {
            return $default;
        }

        return (int) $trimmed;
    }

    public static function getFloat(string $key, ?float $default = null): ?float
    {
        $trimmed = static::getTrimmedValue($key);
        if ($trimmed === null || !is_numeric($trimmed)) {
            return $default;
        }

        return (float) $trimmed;
    }

    public static function getBool(string $key, ?bool $default = null): ?bool
    {
        $trimmed = static::getTrimmedValue($key);
        if ($trimmed === null) {
            return $default;
        }

        return filter_var($trimmed, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    public static function getArray(string $key, array $default = []): array
    {
        $trimmed = static::getTrimmedValue($key);
        if ($trimmed === null) {
            return $default;
        }

        $decoded = json_decode($trimmed, true);

        return (json_last_error() === JSON_ERROR_NONE && is_array($decoded))
            ? $decoded
            : $default;
    }

    public static function hasKey(string $key, bool $onlyActive = true): bool
    {
        $normalizedKey = trim($key);
        if ($normalizedKey === '') {
            return false;
        }

        $query = static::query()->where('key', $normalizedKey);

        if ($onlyActive) {
            $query->active();
        }

        return $query->exists();
    }

    /**
     * Retrieve multiple active configuration values by key in a single query.
     *
     * @param  array<int, string>  $keys
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    public static function getMany(array $keys, array $defaults = []): array
    {
        $normalizedKeys = static::normalizeKeys($keys);
        if ($normalizedKeys === []) {
            return [];
        }

        $stored = static::active()
            ->whereIn('key', $normalizedKeys)
            ->pluck('value', 'key')
            ->all();

        $results = [];
        foreach ($normalizedKeys as $key) {
            $value = $stored[$key] ?? null;
            $results[$key] = $value !== null ? $value : ($defaults[$key] ?? null);
        }

        return $results;
    }

    /**
     * Return all active key-value pairs sorted by key.
     *
     * @return array<string, ?string>
     */
    public static function allActive(): array
    {
        return static::active()
            ->orderBy('key')
            ->pluck('value', 'key')
            ->all();
    }

    public static function removeKey(string $key): bool
    {
        $normalizedKey = trim($key);
        if ($normalizedKey === '') {
            return false;
        }

        $setting = static::where('key', $normalizedKey)->first();

        return $setting ? (bool) $setting->delete() : false;
    }

    /**
     * Safely query an active AppSetting value by key, returning $default if
     * the settings table is unavailable or the setting is missing/disabled.
     */
    public static function safeGetValue(string $key, mixed $default = null): mixed
    {
        try {
            if (!Schema::hasTable((new static())->getTable())) {
                return $default;
            }

            return static::getValue($key, $default);
        } catch (Throwable) {
            return $default;
        }
    }

    /**
     * Resolve selectable key-label options from an active AppSetting entry,
     * falling back to $defaultOptions when missing, disabled, or empty.
     *
     * @param  array<int|string, AppSettingOption|string>  $defaultOptions
     * @param  array<string, string>                       $labelMap
     * @return array<int, AppSettingOption>
     */
    public static function getOptions(string $key, array $defaultOptions = [], array $labelMap = []): array
    {
        $raw = static::safeGetValue($key);
        $parsed = static::parseOptions($raw !== null ? (string) $raw : null, $labelMap);

        return $parsed !== [] ? $parsed : static::buildDefaultOptions($defaultOptions, $labelMap);
    }

    /**
     * Resolve a display label for a stored option value against an AppSetting key.
     *
     * @param  array<int|string, AppSettingOption|string>  $defaultOptions
     * @param  array<string, string>                       $labelMap
     */
    public static function resolveOptionLabel(
        string $key,
        ?string $value,
        array $defaultOptions = [],
        array $labelMap = [],
        string $emptyFallback = '--'
    ): string {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return $emptyFallback;
        }

        foreach (static::getOptions($key, $defaultOptions, $labelMap) as $option) {
            if ($option->value === $trimmed || strcasecmp($option->value, $trimmed) === 0) {
                return $option->label();
            }
        }

        return static::resolveFallbackLabel($trimmed, null, $labelMap);
    }

    /**
     * Parse raw AppSetting option string (JSON array/map/objects, or delimited
     * items such as "Key* Label", "Key:Label", "Key=Label") into options.
     *
     * @param  array<string, string>  $labelMap
     * @return array<int, AppSettingOption>
     */
    public static function parseOptions(?string $raw, array $labelMap = []): array
    {
        if ($raw === null) {
            return [];
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return [];
        }

        $decoded = json_decode($trimmed, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return static::parseDecodedOptionArray($decoded, $labelMap);
        }

        return static::parseDelimitedOptionString($trimmed, $labelMap);
    }

    /**
     * @param  array<mixed>           $decoded
     * @param  array<string, string>  $labelMap
     * @return array<int, AppSettingOption>
     */
    protected static function parseDecodedOptionArray(array $decoded, array $labelMap = []): array
    {
        $options = [];
        $seen = [];

        if (array_is_list($decoded)) {
            foreach ($decoded as $entry) {
                if (is_array($entry)) {
                    $value = $entry['value'] ?? $entry['key'] ?? $entry['code'] ?? $entry['name'] ?? $entry['label'] ?? $entry['title'] ?? null;
                    $label = $entry['label'] ?? $entry['name'] ?? $entry['title'] ?? null;
                    static::appendOptionItem($options, $seen, $value, $label, $labelMap);
                } elseif (is_scalar($entry)) {
                    static::appendDelimitedOptionItem($options, $seen, (string) $entry, $labelMap);
                }
            }

            return $options;
        }

        foreach ($decoded as $key => $label) {
            static::appendOptionItem($options, $seen, $key, is_scalar($label) ? $label : null, $labelMap);
        }

        return $options;
    }

    /**
     * @param  array<string, string>  $labelMap
     * @return array<int, AppSettingOption>
     */
    protected static function parseDelimitedOptionString(string $raw, array $labelMap = []): array
    {
        $options = [];
        $seen = [];
        $parts = preg_split('/[\r\n,]+/', $raw) ?: [];

        foreach ($parts as $part) {
            static::appendDelimitedOptionItem($options, $seen, $part, $labelMap);
        }

        return $options;
    }

    /**
     * @param  array<int, AppSettingOption>  $options
     * @param  array<string, bool>           $seen
     * @param  array<string, string>         $labelMap
     */
    protected static function appendDelimitedOptionItem(
        array &$options,
        array &$seen,
        string $rawItem,
        array $labelMap = []
    ): void {
        $item = trim($rawItem);
        if ($item === '') {
            return;
        }

        if (str_contains($item, '*')) {
            [$key, $label] = explode('*', $item, 2);
            static::appendOptionItem($options, $seen, $key, $label, $labelMap);
            return;
        }

        if (preg_match('/^([^:=]+?)[:=](.+)$/', $item, $matches)) {
            static::appendOptionItem($options, $seen, $matches[1], $matches[2], $labelMap);
            return;
        }

        static::appendOptionItem($options, $seen, $item, null, $labelMap);
    }

    /**
     * @param  array<int|string, AppSettingOption|string>  $defaults
     * @param  array<string, string>                       $labelMap
     * @return array<int, AppSettingOption>
     */
    protected static function buildDefaultOptions(array $defaults, array $labelMap = []): array
    {
        $options = [];
        $seen = [];

        foreach ($defaults as $key => $item) {
            if ($item instanceof AppSettingOption) {
                static::appendOptionItem($options, $seen, $item->value, $item->label, $labelMap);
                continue;
            }

            if (is_string($key) && is_scalar($item)) {
                static::appendOptionItem($options, $seen, $key, $item, $labelMap);
                continue;
            }

            if (is_scalar($item)) {
                static::appendDelimitedOptionItem($options, $seen, (string) $item, $labelMap);
            }
        }

        return $options;
    }

    /**
     * @param  array<int, AppSettingOption>  $options
     * @param  array<string, bool>           $seen
     * @param  array<string, string>         $labelMap
     */
    protected static function appendOptionItem(
        array &$options,
        array &$seen,
        mixed $value,
        mixed $explicitLabel = null,
        array $labelMap = []
    ): void {
        if (!is_scalar($value)) {
            return;
        }

        $normalizedValue = trim((string) $value);
        if ($normalizedValue === '' || isset($seen[$normalizedValue])) {
            return;
        }

        $seen[$normalizedValue] = true;
        $label = static::resolveFallbackLabel($normalizedValue, $explicitLabel, $labelMap);

        $options[] = new AppSettingOption($normalizedValue, $label);
    }

    /**
     * @param  array<string, string>  $labelMap
     */
    protected static function resolveFallbackLabel(
        string $normalizedValue,
        mixed $explicitLabel = null,
        array $labelMap = []
    ): string {
        $labelText = is_scalar($explicitLabel) ? trim((string) $explicitLabel) : '';
        if ($labelText !== '' && $labelText !== $normalizedValue) {
            return $labelText;
        }

        $lower = strtolower($normalizedValue);
        if (isset($labelMap[$normalizedValue])) {
            return $labelMap[$normalizedValue];
        }
        if (isset($labelMap[$lower])) {
            return $labelMap[$lower];
        }

        return $normalizedValue;
    }

    protected static function getTrimmedValue(string $key): ?string
    {
        $value = static::getValue($key);
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    protected static function normalizeValueForStorage(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_array($value) || is_object($value)) {
            return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        return (string) $value;
    }

    /**
     * @param  array<int, mixed>  $keys
     * @return array<int, string>
     */
    protected static function normalizeKeys(array $keys): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn ($key) => trim((string) $key), $keys),
            fn ($key) => $key !== ''
        )));
    }
}
