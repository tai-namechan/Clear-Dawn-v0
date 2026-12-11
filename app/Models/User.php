<?php

namespace App\Models;

use App\Enums\AppFeature;
use App\Enums\AppTheme;
use App\Enums\ThemeSeason;
use App\Enums\ThemeSport;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $apple_id
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property string|null $timezone
 * @property AppTheme $theme
 * @property ThemeSeason $theme_season
 * @property ThemeSport $theme_sport
 * @property Collection<int, AppFeature>|null $features
 * @property CarbonImmutable|null $features_chosen_at
 * @property int $memory_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * MustVerifyEmail は必須。Illuminate\Auth\Middleware\EnsureEmailIsVerified は
 * `$user instanceof MustVerifyEmail` を条件に判定するため、これを外すと
 * 全ルートに付与された 'verified' ミドルウェアが黙って no-op になり、
 * 確認メールの送信も止まる（docs/audit/2026-07-26-pre-release-audit.md C-1）。
 */
#[Fillable(['name', 'email', 'password', 'timezone'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'apple_id'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * 作成直後（DB から読み直す前）でもテーマが決まっているよう、DB の既定値と揃える。
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'theme' => 'standard',
        'theme_season' => 'auto',
        'theme_sport' => 'baseball',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'theme' => AppTheme::class,
            'theme_season' => ThemeSeason::class,
            'theme_sport' => ThemeSport::class,
            'features' => AsEnumCollection::of(AppFeature::class),
            'features_chosen_at' => 'datetime',
        ];
    }

    /**
     * 使う機能（docs/product/feature-selection.md）。決まった順番（ナビの順）で、未選択なら全部。
     *
     * @return list<AppFeature>
     */
    public function enabledFeatures(): array
    {
        if ($this->features === null || $this->features->isEmpty()) {
            return AppFeature::cases();
        }

        return array_values(array_filter(
            AppFeature::cases(),
            fn (AppFeature $feature): bool => $this->features->contains($feature),
        ));
    }

    /**
     * 初回の機能の選択を済ませたか。
     */
    public function hasChosenFeatures(): bool
    {
        return $this->features_chosen_at !== null;
    }

    /**
     * 使う機能を保存する（初回の選択画面と設定 > 機能で共通）。
     *
     * @param  list<AppFeature>  $features  1 つ以上
     */
    public function chooseFeatures(array $features): void
    {
        $this->features = collect($features);
        $this->features_chosen_at ??= CarbonImmutable::now();
        $this->save();
    }

    /**
     * @return HasMany<Issue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }

    /**
     * @return HasMany<LifeArea, $this>
     */
    public function lifeAreas(): HasMany
    {
        return $this->hasMany(LifeArea::class);
    }

    /**
     * @return HasMany<MatrixCell, $this>
     */
    public function matrixCells(): HasMany
    {
        return $this->hasMany(MatrixCell::class);
    }

    /**
     * @return HasMany<ActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * @return HasMany<Video, $this>
     */
    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
    }

    /**
     * @return HasMany<RoutineItem, $this>
     */
    public function routineItems(): HasMany
    {
        return $this->hasMany(RoutineItem::class);
    }

    /**
     * @return HasMany<Routine, $this>
     */
    public function routines(): HasMany
    {
        return $this->hasMany(Routine::class);
    }

    /**
     * @return HasMany<RoutinePlan, $this>
     */
    public function routinePlans(): HasMany
    {
        return $this->hasMany(RoutinePlan::class);
    }

    /**
     * @return HasMany<RoutineSession, $this>
     */
    public function routineSessions(): HasMany
    {
        return $this->hasMany(RoutineSession::class);
    }

    /**
     * @return HasMany<MetricRecord, $this>
     */
    public function metricRecords(): HasMany
    {
        return $this->hasMany(MetricRecord::class);
    }

    /**
     * @return HasMany<FoodItem, $this>
     */
    public function foodItems(): HasMany
    {
        return $this->hasMany(FoodItem::class);
    }

    /**
     * @return HasMany<MealEntry, $this>
     */
    public function mealEntries(): HasMany
    {
        return $this->hasMany(MealEntry::class);
    }

    /**
     * @return HasMany<NutritionGoal, $this>
     */
    public function nutritionGoals(): HasMany
    {
        return $this->hasMany(NutritionGoal::class);
    }

    /**
     * @return HasMany<Goal, $this>
     */
    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class);
    }

    /**
     * @return HasMany<Program, $this>
     */
    public function programs(): HasMany
    {
        return $this->hasMany(Program::class);
    }

    /**
     * @return HasMany<PersonalProfileEntry, $this>
     */
    public function personalProfileEntries(): HasMany
    {
        return $this->hasMany(PersonalProfileEntry::class);
    }

    /**
     * @return HasMany<DailyCheckin, $this>
     */
    public function dailyCheckins(): HasMany
    {
        return $this->hasMany(DailyCheckin::class);
    }

    /**
     * @return HasMany<SymptomObservation, $this>
     */
    public function symptomObservations(): HasMany
    {
        return $this->hasMany(SymptomObservation::class);
    }

    /**
     * @return HasMany<DailyResourceState, $this>
     */
    public function dailyResourceStates(): HasMany
    {
        return $this->hasMany(DailyResourceState::class);
    }

    /**
     * @return HasMany<Recommendation, $this>
     */
    public function recommendations(): HasMany
    {
        return $this->hasMany(Recommendation::class);
    }

    /**
     * @return HasMany<RuleDefinition, $this>
     */
    public function ruleDefinitions(): HasMany
    {
        return $this->hasMany(RuleDefinition::class);
    }

    /**
     * @return HasMany<NutritionTargetProfile, $this>
     */
    public function nutritionTargetProfiles(): HasMany
    {
        return $this->hasMany(NutritionTargetProfile::class);
    }

    /**
     * @return HasMany<UserModuleSetting, $this>
     */
    public function moduleSettings(): HasMany
    {
        return $this->hasMany(UserModuleSetting::class);
    }

    /**
     * @return HasMany<BodyMeasurement, $this>
     */
    public function bodyMeasurements(): HasMany
    {
        return $this->hasMany(BodyMeasurement::class);
    }
}
