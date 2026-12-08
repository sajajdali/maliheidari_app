<?php

namespace App\Domain\Clients\Models;

use App\Domain\Billing\Models\Order;
use App\Domain\InBody\Models\InBodyScan;
use App\Domain\InBody\Models\ProgressPhoto;
use App\Domain\InBody\Models\WeightEntry;
use App\Domain\Logging\Models\DailySummary;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Messaging\Models\InboxMessage;
use App\Domain\Programs\Models\Program;
use App\Domain\Staff\Models\Staff;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Client extends Authenticatable
{
    use HasApiTokens, SoftDeletes;

    protected $fillable = [
        'code', 'first_name', 'last_name', 'mobile', 'avatar_path', 'email',
        'gender', 'birth_date', 'height_cm', 'wrist_cm', 'national_id',
        'city', 'job', 'referrer', 'status', 'chat_enabled',
        'intake_completed', 'assigned_staff_id', 'last_seen_at', 'push_prefs', 'water_target',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'chat_enabled' => 'boolean',
            'intake_completed' => 'boolean',
            'last_seen_at' => 'datetime',
            'push_prefs' => 'array',
        ];
    }

    /** @var list<string> */
    protected $appends = ['avatar_url'];

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /** Signed URL of the client's profile photo (WebP), or null. */
    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar_path ? \App\Services\Media\SignedMediaUrl::make($this->avatar_path, 720) : null;
    }

    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'assigned_staff_id');
    }

    public function programs(): HasMany
    {
        return $this->hasMany(Program::class)->orderByDesc('starts_on');
    }

    public function activeProgram(): HasOne
    {
        return $this->hasOne(Program::class)->where('status', 'active')->latestOfMany('id');
    }

    public function latestProgram(): HasOne
    {
        return $this->hasOne(Program::class)->latestOfMany('id');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(ClientVisit::class);
    }

    public function inbodyScans(): HasMany
    {
        return $this->hasMany(InBodyScan::class)->orderByDesc('scan_date')->orderByDesc('id');
    }

    public function latestConfirmedInBody(): HasOne
    {
        return $this->hasOne(InBodyScan::class)->where('status', 'confirmed')->latestOfMany('id');
    }

    public function weightEntries(): HasMany
    {
        return $this->hasMany(WeightEntry::class)->orderBy('recorded_on')->orderBy('id');
    }

    public function progressPhotos(): HasMany
    {
        return $this->hasMany(ProgressPhoto::class)->orderByDesc('taken_on');
    }

    public function foodLogs(): HasMany
    {
        return $this->hasMany(FoodLog::class);
    }

    public function dailySummaries(): HasMany
    {
        return $this->hasMany(DailySummary::class);
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(\App\Domain\Messaging\Models\PushSubscription::class);
    }

    public function inboxMessages(): HasMany
    {
        return $this->hasMany(InboxMessage::class)->orderByDesc('created_at');
    }

    public function diseases(): HasMany
    {
        return $this->hasMany(ClientDisease::class);
    }

    public function adminNotes(): HasMany
    {
        return $this->hasMany(AdminNote::class)->orderByDesc('pinned')->orderByDesc('created_at');
    }

    public function questionnaireResponses(): HasMany
    {
        return $this->hasMany(QuestionnaireResponse::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->orderByDesc('created_at');
    }
}
