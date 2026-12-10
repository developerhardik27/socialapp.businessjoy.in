<?php

namespace App\Models\v4_4_4;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class FamilyPerson extends Model
{
    use HasFactory;
    protected $connection = 'dynamic_connection';

    protected $table = 'family_person';

    protected $guarded = [];

    /**
     * Set to true by a controller when an admin intentionally changes
     * member_id by hand. Not a DB column.
     */
    public $memberIdManual = false;

    /**
     * Auto-assign a member_id (e.g. SNM_01) to every new family person.
     * Uses the member_id_settings row with a row lock so concurrent
     * creates inside a transaction can never produce a duplicate.
     * Existing rows keep member_id = null; IDs are never reused.
     * When member_id_settings.enabled = false, nothing is assigned and
     * no number is consumed.
     */
    protected static function booted()
    {
        static::creating(function ($person) {
            if (empty($person->member_id)) {
                $person->member_id = static::nextMemberId();
            }
        });

        static::updating(function ($person) {
            if ($person->isDirty('member_id') && !$person->memberIdManual) {
                $person->member_id = $person->getOriginal('member_id');
            }
        });
    }

    /**
     * Read + increment the member_id counter under a row lock.
     * Joins the caller's transaction when one exists.
     */
    public static function nextMemberId()
    {
        return DB::connection('dynamic_connection')->transaction(function () {
            $settings = DB::connection('dynamic_connection')
                ->table('member_id_settings')
                ->lockForUpdate()
                ->first();

            if (!$settings) {
                DB::connection('dynamic_connection')->table('member_id_settings')->insertOrIgnore([
                    'id'               => 1,
                    'member_id_prefix' => 'SNM_',
                    'member_id_next'   => 1,
                    'member_id_digits' => 2,
                ]);
                $settings = DB::connection('dynamic_connection')
                    ->table('member_id_settings')
                    ->lockForUpdate()
                    ->first();
            }

            if (!(bool) ($settings->enabled ?? true)) {
                return null;
            }

            $memberId = $settings->member_id_prefix . str_pad($settings->member_id_next, $settings->member_id_digits, '0', STR_PAD_LEFT);

            DB::connection('dynamic_connection')
                ->table('member_id_settings')
                ->where('id', $settings->id)
                ->increment('member_id_next');

            return $memberId;
        });
    }

    public function shakhMaster()
    {
        return $this->belongsTo(Shakh::class, 'shakh_id');
    }

    /**
     * `shakh` resolves to the master list name when a valid shakh_id exists.
     * Falls back to the stored free-text value (legacy / unmatched records).
     */
    public function getShakhAttribute($value)
    {
        $shakhId = $this->attributes['shakh_id'] ?? null;
        if ($shakhId) {
            $master = $this->shakhMaster;
            if ($master && !empty($master->name)) {
                return $master->name;
            }
        }
        return $value;
    }
}
