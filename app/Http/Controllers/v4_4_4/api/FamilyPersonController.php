<?php

namespace App\Http\Controllers\v4_4_4\api;
use App\Models\v4_4_4\Family;
use App\Models\v4_4_4\FamilyPerson;
use App\Models\v4_4_4\Member;
use App\Models\User;
use App\Models\userrolepermission;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;

class FamilyPersonController extends commonController
{
    public $userId, $companyId, $masterdbname, $rp, $familyrelationModel, $familyModel, $familyPersonModel, $businesscategoryModel, $businesssubcategoryModel, $data_formateModel,$user_permissionModel,$karobarimemberModel,$shakhModel;
    public function __construct(Request $request)
    {

        $this->companyId = $request->company_id;
        $this->userId = $request->user_id;

        $this->dbname($this->companyId);
        $this->requireTenantTable('family_person', 'Family');
        $user_rp = DB::connection('dynamic_connection')->table('user_permissions')->where('user_id', $this->userId)->value('rp');

        if (empty($user_rp)) {
            $this->customerrorresponse();
        }

        $this->rp = json_decode($user_rp, true);

        $this->masterdbname = DB::connection()->getDatabaseName();
        $this->familyrelationModel = $this->getmodel('FamilyRelation');
        $this->familyModel = $this->getmodel('Family');
        $this->familyPersonModel= $this->getmodel('FamilyPerson');
        $this->memberModel = $this->getmodel('Member');
        $this->businesscategoryModel = $this->getmodel('BusinessCategory');
        $this->businesssubcategoryModel = $this->getmodel('BusinessSubCategory');
        $this->user_permissionModel = $this->getmodel('user_permission');
         $this->karobarimemberModel = $this->getmodel('karobarimember');
         $this->shakhModel = $this->getmodel('Shakh');

    }
    // family index with all family persons and user details
    public function familyIndex(Request $request)
    {
        if ($this->rp['societymodule']['familymembers']['view'] != 1) {
            return $this->successresponse(500, 'message', 'You are Unauthorized');
        }

        $family = $this->familyModel::where('is_deleted', 0);

        if ($this->rp['societymodule']['familymembers']['alldata'] != 1) {
            $family = $family->where('created_by', $this->userId);
        }

        // review-account sample family stays invisible to real members;
        // the review account sees only its own family
        $reviewFamilyIds = $this->reviewFamilyIds();
        if ($this->isReviewAccountUser()) {
            $family->whereIn('id', $reviewFamilyIds);
        } elseif (!empty($reviewFamilyIds) && !$this->isModeratorOrAdmin()) {
            $family->whereNotIn('id', $reviewFamilyIds);
        }

        // families whose head still owes first-login setup stay invisible
        $pending = $this->hiddenPendingPersonIds();
        if (!empty($pending)) {
            $family->whereNotIn('mainFamilyPersonId', $pending);
        }

        $family = $family->get();

        if ($family->isEmpty()) {
            return DataTables::of($family)
                ->with([
                    'status' => 404,
                    'message' => 'No Data Found',
                ])
                ->make(true);
        }

        $allPersonIds = $family->flatMap(function ($item) {
            return json_decode($item->familyPersonIds, true) ?? [];
        })->unique()->values()->all();

        $userImages = User::whereIn('family_person_id', $allPersonIds)
            ->where('is_deleted', 0)
            ->pluck('img', 'family_person_id');

        $family->map(function ($item) use ($userImages) {
            $ids = json_decode($item->familyPersonIds, true) ?? [];

            $item->family_persons = $this->familyPersonModel::with('shakhMaster')
                ->whereIn('id', $ids)->get()
                ->each(function ($person) use ($userImages) {
                    $this->attachUserImage($person, $userImages[$person->id] ?? null);
                });

            return $item;
        });

        return DataTables::of($family)->with([
            'status' => 200,
        ])->make(true);
    }
    // family store with all family persons and user details
    // public function familyStore(Request $request)
    // {
    //     if ($this->rp['societymodule']['familymembers']['add'] != 1) {
    //         return $this->successresponse(500, 'message', 'You are Unauthorized');
    //     }
    //     $validator = Validator::make($request->all(), [
    //         'famliypersons' => 'required|array',
    //         'famliypersons.*.email' => 'required|email',
    //     ]);
    //     if ($validator->fails()) {
    //         return $this->successresponse(422, 'message', $validator->errors()->first());
    //     }
    //    $mainMembers = array_filter($request->famliypersons, function ($person) {
    //         return isset($person['main_family_member']) && $person['main_family_member'] == 1;
    //     });
    //     foreach ($request->famliypersons as $index => $person) {
    //          if(isset($person['email']) && !empty($person['email'])) {
    //             $checkEmail = User::where('email', $person['email'])
    //                 ->where('is_deleted', 0)
    //                 ->first();
    //             if ($checkEmail) {
    //                 return $this->successresponse(422, 'message', "Email already exists for family member at index {$index}");
    //             }
    //         }
    //         if (isset($person['main_family_member']) && $person['main_family_member'] == 1) {
    //             if ($person['lifetime_member_no'] !== null && $person['lifetime_member_no'] !== ''){
    //                 $checkLifetimeMemberNo = $this->memberModel::where('lifetime_member_no', $person['lifetime_member_no'])->where('is_deleted', 0)->first();
    //                 if($checkLifetimeMemberNo){
    //                     return $this->successresponse(422, 'message', "Lifetime member number already exists for main family member at index {$index}");
    //                 }
    //             }

    //             if ($person['receipt_number'] !== null && $person['receipt_number'] !== '') {
    //                 $checkReceiptNumber = $this->memberModel::where('receipt_number', $person['receipt_number'])->where('is_deleted', 0)->first();
    //                 if($checkReceiptNumber){
    //                     return $this->successresponse(422, 'message', "Receipt number already exists for main family member at index {$index}");
    //                 }
    //             }
    //         }
    //     }
    //     if (count($mainMembers) == 0) {
    //         return $this->successresponse(422, 'message', 'Main family member is required');
    //     }

    //     if (count($mainMembers) > 1) {
    //         return $this->successresponse(422, 'message', 'Only one main family member is allowed');
    //     }

    //     // Get the single main member
    //     $hasMainMember = array_values($mainMembers)[0];
    //     if ($hasMainMember) {
    //         $mainMenberFullname = ($hasMainMember['first_name'] ?? '') . ' ' .
    //                       ($hasMainMember['last_name'] ?? '') . ' ' .
    //                       ($hasMainMember['surname'] ?? '');
    //         $familystore = [
    //             'mainFamilyMemberFullName' => $mainMenberFullname,
    //             'familyPersonIds' => null,
    //             'mainFamilyPersonId' => null,
    //             'created_by' => $this->userId,
    //         ];
    //         $family = $this->familyModel::create($familystore);
    //     } else {
    //         return $this->successresponse(422, 'message', 'Main family member is required');
    //     }
    //     if(!empty($request->famliypersons)){
    //         foreach($request->famliypersons as $familyPerson){
    //             $familyPersonStoredata = [
    //                 'family_id' => $family->id,
    //                 'first_name' => $familyPerson['first_name'] ?? '',
    //                 'last_name' => $familyPerson['last_name'] ?? '',
    //                 'surname' => $familyPerson['surname'] ?? '',
    //                 'full_name' => ($familyPerson['first_name'] ?? '') . ' ' . ($familyPerson['last_name'] ?? '') . ' ' . ($familyPerson['surname'] ?? ''),
    //                 'dob' => !empty($familyPerson['dob']) ? $familyPerson['dob'] : null,
    //                 'age' => !empty($familyPerson['age']) ? $familyPerson['age'] : null,
    //                 'email' => $familyPerson['email'] ?? '',
    //                 'mobile' => $familyPerson['mobile'] ?? '',
    //                 'address_house_no_building_name' => $familyPerson['address_house_no_building_name'] ?? '',
    //                 'address_landmark' => $familyPerson['address_landmark'] ?? '',
    //                 'address_area' => $familyPerson['address_area'] ?? '',
    //                 'address_country_id' => !empty($familyPerson['address_country_id']) ? $familyPerson['address_country_id'] : null,
    //                 'address_state_id' => !empty($familyPerson['address_state_id']) ? $familyPerson['address_state_id'] : null,
    //                 'address_city_id' => !empty($familyPerson['address_city_id']) ? $familyPerson['address_city_id'] : null,
    //                 'address_pincode' => !empty($familyPerson['address_pincode']) ? $familyPerson['address_pincode'] : null,
    //                 'marital_status' => $familyPerson['marital_status'] ?? '',
    //                 'gender' => $familyPerson['gender'] ?? '',
    //                 'job_role' => $familyPerson['job_role'] ?? '',
    //                 'company_name' => $familyPerson['company_name'] ?? '',
    //                 'company_house_no_building_name' => $familyPerson['company_house_no_building_name'] ?? '',
    //                 'company_landmark' => $familyPerson['company_landmark'] ?? '',
    //                 'company_area' => $familyPerson['company_area'] ?? '',
    //                 'company_country_id' => !empty($familyPerson['company_country_id']) ? $familyPerson['company_country_id'] : null,
    //                 'company_state_id' => !empty($familyPerson['company_state_id']) ? $familyPerson['company_state_id'] : null,
    //                 'company_city_id' => !empty($familyPerson['company_city_id']) ? $familyPerson['company_city_id'] : null,
    //                 'company_pincode' => !empty($familyPerson['company_pincode']) ? $familyPerson['company_pincode'] : null,
    //                 'business_intro' => $familyPerson['business_intro'] ?? '',
    //                 'services' => $familyPerson['services'] ?? '',
    //                 'seo_keywords' => $familyPerson['seo_keywords'] ?? '',
    //                 'business_category' => !empty($familyPerson['business_category']) ? $familyPerson['business_category'] : null,
    //                 'business_subcategory' => !empty($familyPerson['business_subcategory']) ? $familyPerson['business_subcategory'] : null,
    //                 'main_family_member' => $familyPerson['main_family_member'] ?? 0,
    //                 'relationship_id' => !empty($familyPerson['relationship_id']) ? $familyPerson['relationship_id'] : null,
    //                 'shakh' => $familyPerson['shakh'] ?? '',
    //                 'created_by' => $this->userId,
    //             ];
    //             $familyPersonstore = $this->familyPersonModel::create($familyPersonStoredata);
                
    //             $passwordtoken = Str::random(40);
    //             if($familyPersonstore){
    //                 $familyPersonIds[] = (string) $familyPersonstore->id;
    //                 // Update main family table add main family person id and if this main family person then add member record
    //                 if ($familyPersonstore->main_family_member == 1){
    //                     $this->familyModel::where('id', $familyPersonstore->family_id)->update(['mainFamilyPersonId' => $familyPersonstore->id]);
    //                     $member = [
    //                         'family_id' => $familyPersonstore->family_id,
    //                         'family_person_id' => $familyPersonstore->id,
    //                         'lifetime_member_no' => $familyPerson['lifetime_member_no'] ?? '',
    //                         'receipt_number' => $familyPerson['receipt_number'] ?? '',
    //                         'status'      => ($familyPerson['lifetime_member_no'] && $familyPerson['receipt_number']) ? 1 : 0,
    //                         'created_by' => $this->userId,
    //                     ];
    //                 $memberstore = $this->memberModel::create($member);
    //                 $userdata = [
    //                         'firstname' => $familyPersonstore->first_name,
    //                         'lastname' => $familyPersonstore->last_name,
    //                         'role' => 3,
    //                         'email' => $familyPersonstore->email,
    //                         'password' => Hash::make($familyPersonstore->email),
    //                         'contact_no' => $familyPersonstore->mobile,
    //                         'country_id' => $familyPersonstore->address_country_id,
    //                         'state_id' => $familyPersonstore->address_state_id,
    //                         'city_id' => $familyPersonstore->address_city_id,
    //                         'pincode' => $familyPersonstore->address_pincode,
    //                         'role_permissions' => 2,
    //                         'pass_token' => $passwordtoken,
    //                         'company_id' => $this->companyId,
    //                         'family_person_id' => $familyPersonstore->id,
    //                         'created_by' => $this->userId
    //                     ];
    //                     $rp = userrolepermission::where('id', 2)->first();
    //                     $user_rp = $rp->role_permissions;
    //                     $users = User::create($userdata);
    //                     $userrp = $this->user_permissionModel::create([
    //                         'user_id' => $users->id,
    //                         'rp' => $user_rp,
    //                         'created_by' => $this->userId
    //                     ]);
    //                 }
    //                 else{
    //                 $userdata = [
    //                         'firstname' => $familyPersonstore->first_name,
    //                         'lastname' => $familyPersonstore->last_name,
    //                         'role' => 3,
    //                         'email' => $familyPersonstore->email,
    //                         'password' => Hash::make($familyPersonstore->email),
    //                         'contact_no' => $familyPersonstore->mobile,
    //                         'country_id' => $familyPersonstore->address_country_id,
    //                         'state_id' => $familyPersonstore->address_state_id,
    //                         'city_id' => $familyPersonstore->address_city_id,
    //                         'pincode' => $familyPersonstore->address_pincode,
    //                         'role_permissions' => 1,
    //                         'pass_token' => $passwordtoken,
    //                         'company_id' => $this->companyId,
    //                         'family_person_id' => $familyPersonstore->id,
    //                         'created_by' => $this->userId
    //                     ];
    //                     $rp = userrolepermission::where('id', 1)->first();
    //                     $users = User::create($userdata);
    //                     $user_rp = $rp->role_permissions;
    //                     $userrp = $this->user_permissionModel::create([
    //                         'user_id' => $users->id,
    //                         'rp' => $user_rp,
    //                         'created_by' => $this->userId
    //                     ]);
    //                 }
    //             }

    //         }
    //         $this->familyModel::where('id', $family['id'])->update(['familyPersonIds' => json_encode($familyPersonIds)]);

    //     }
    //     else{
    //         return $this->successresponse(422, 'message', 'Family persons are required');
    //     }
    //     return $this->successresponse(200, 'message', 'Family and family persons created successfully');
        
    // }
    // Convert "", "  ", null to null. Keeps 0 and "0" as valid values.
    private function blankToNull($value)
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        return ($value === '' || $value === null) ? null : $value;
    }

    /** null, '', 0 and '0000-00-00' all count as "not filled yet". */
    private function isEmptyStoredValue($value): bool
    {
        if ($value instanceof \Carbon\Carbon || $value instanceof \DateTimeInterface) {
            $value = $value->format('Y-m-d');
        }
        return $value === null || $value === '' || $value === 0 || $value === '0' || $value === '0000-00-00';
    }

    /**
     * Display full name. Men: first + father(last_name) + grandfather + surname.
     * Women (and unknown gender): first + last_name + surname (unchanged).
     */
    private function buildFullName($first, $last, $grandfather, $surname, $gender = null)
    {
        $parts = [$first, $last];
        if (mb_strtolower((string) $gender) === 'male') {
            $parts[] = $grandfather;
        }
        $parts[] = $surname;
        return implode(' ', array_filter(array_map('trim', array_filter($parts))));
    }

    /**
     * Attach the linked user's profile image (users.img) to a family person record.
     * Image is stored as "{companyId}/user_{userId}/{filename}" under public/uploads.
     */
    private function attachUserImage($person, $img)
    {
        $person->img = $img;
        $person->image_url = $img ? url('uploads/' . $img) : null;
        return $person;
    }

    /**
     * Store an uploaded family person image into the linked user's img field.
     * Follows the same convention as userController image uploads.
     */
    private function storeFamilyPersonImage($file, $user)
    {
        if (!$file || !$user) {
            return;
        }

        $imageName = self::safeFileName($file, $user->firstname);
        $dirPath = public_path('uploads/') . $this->companyId . '/user_' . $user->id;

        if (!file_exists($dirPath)) {
            mkdir($dirPath, 0755, true);
        }

        if ($file->move($dirPath, $imageName)) {
            if (!empty($user->img)) {
                $oldImagePath = public_path('uploads/') . $user->img;
                if (is_file($oldImagePath)) {
                    unlink($oldImagePath);
                }
            }
            $user->img = $this->companyId . '/user_' . $user->id . '/' . $imageName;
            $user->save();
        }
    }

    /**
     * Fields added for work type / education / shakh master.
     * On update these preserve existing values when not supplied.
     */
    private function newPersonFields()
    {
        return [
            'shakh', 'shakh_id',
            'work_type', 'retired_title', 'retired_description',
            'study_level', 'study_institute', 'study_course', 'study_year',
            'education', 'blood_type', 'grandfather_name', 'willing_to_donate',
        ];
    }

    /**
     * Resolve shakh_id / legacy free-text shakh into personData.
     * - shakh_id supplied: use it only when it points to an active master
     *   record and sync the denormalized `shakh` text column with its name.
     * - only shakh text supplied: keep the text and link the matching
     *   master record (case-insensitive, trimmed) when one exists.
     * - neither supplied: personData untouched (preserve existing values).
     */
    private function resolveShakhFields(array $input, array $personData)
    {
        if (!array_key_exists('shakh_id', $input) && !array_key_exists('shakh', $input)) {
            return $personData;
        }

        if (array_key_exists('shakh_id', $input)) {
            $shakhId = $this->blankToNull($input['shakh_id'] ?? null);
            $personData['shakh_id'] = null;
            if ($shakhId !== null) {
                $shakh = $this->shakhModel::where('id', $shakhId)->where('is_deleted', 0)->first();
                if ($shakh) {
                    $personData['shakh_id'] = $shakh->id;
                    $personData['shakh'] = $shakh->name;
                } else {
                    $personData['shakh'] = $this->blankToNull($input['shakh'] ?? null);
                }
            } else {
                $personData['shakh'] = $this->blankToNull($input['shakh'] ?? null);
            }
            return $personData;
        }

        $text = $this->blankToNull($input['shakh'] ?? null);
        $personData['shakh'] = $text;
        $personData['shakh_id'] = null;
        if ($text !== null) {
            $match = $this->shakhModel::where('is_deleted', 0)
                ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($text))])
                ->first();
            if ($match) {
                $personData['shakh_id'] = $match->id;
                $personData['shakh'] = $match->name;
            }
        }
        return $personData;
    }

    /**
     * Build the family payload returned by store/update responses.
     */
    private function familyPayload($family)
    {
        $familyPersons = $this->familyPersonModel::with('shakhMaster')
            ->where('family_id', $family->id)
            ->where('is_deleted', 0)
            ->get();

        return [
            'familydetails' => $family->fresh(),
            'familyPersons' => $familyPersons,
        ];
    }

    public function familyStore(Request $request)
    {
        if ($this->rp['societymodule']['familymembers']['add'] != 1) {
            return $this->successresponse(500, 'message', 'You are Unauthorized');
        }

        // ── 1. Validation ────────────────────────────────────────────────
        $validator = Validator::make($request->all(), [
            'famliypersons'                         => 'required|array|min:1',
            'famliypersons.*.first_name'            => 'required|string|max:255',
            'famliypersons.*.email'                 => 'required|email|distinct',
            'famliypersons.*.main_family_member'    => 'required|in:0,1',
            'famliypersons.*.relationship_id'       => 'required_if:famliypersons.*.main_family_member,0|nullable|integer',
            'famliypersons.*.dob'                   => 'nullable|date',
            'famliypersons.*.age'                   => 'nullable|integer|min:0|max:150',
            'famliypersons.*.address_pincode'       => 'nullable|integer',
            'famliypersons.*.company_pincode'       => 'nullable|integer',
            'famliypersons.*.shakh_id'              => 'nullable|integer',
            'famliypersons.*.work_type'             => 'nullable|in:job,business,homemaker,retired,student,farmer,none',
            'famliypersons.*.retired_title'         => 'nullable|string|max:255',
            'famliypersons.*.retired_description'   => 'nullable|string',
            'famliypersons.*.study_level'           => 'nullable|in:school,college',
            'famliypersons.*.study_institute'       => 'nullable|string|max:255',
            'famliypersons.*.study_course'          => 'nullable|string|max:255',
            'famliypersons.*.study_year'            => 'nullable|string|max:255',
            'famliypersons.*.education'             => 'nullable|string|max:255',
            'famliypersons.*.blood_type'            => 'nullable|in:A+,A-,B+,B-,AB+,AB-,O+,O-',
            'famliypersons.*.grandfather_name'      => 'nullable|string|max:255',
            'famliypersons.*.willing_to_donate'     => 'nullable|in:0,1',
            'famliypersons.*.img'                   => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ], [
            'famliypersons.required'                        => 'Family persons are required',
            'famliypersons.array'                           => 'Family persons must be an array',
            'famliypersons.*.first_name.required'           => 'First name is required for family member :position',
            'famliypersons.*.email.required'                => 'Email is required for family member :position',
            'famliypersons.*.email.email'                   => 'Email is invalid for family member :position',
            'famliypersons.*.email.distinct'                => 'Duplicate email found in the list (member :position)',
            'famliypersons.*.main_family_member.required'   => 'Main family member flag is required for member :position',
            'famliypersons.*.main_family_member.in'         => 'Main family member must be 0 or 1 (member :position)',
            'famliypersons.*.relationship_id.required_if'   => 'Relationship is required for family member :position',
            'famliypersons.*.dob.date'                      => 'Date of birth is invalid for member :position',
            'famliypersons.*.age.integer'                   => 'Age must be a number for member :position',
            'famliypersons.*.address_pincode.integer'       => 'Address pincode must be a number for member :position',
            'famliypersons.*.company_pincode.integer'       => 'Company pincode must be a number for member :position',
            'famliypersons.*.shakh_id.integer'              => 'Shakh id must be a number for member :position',
            'famliypersons.*.work_type.in'                  => 'Work type is invalid for member :position',
            'famliypersons.*.study_level.in'                => 'Study level is invalid for member :position',
            'famliypersons.*.img.image'                     => 'Image must be a jpg, jpeg or png file for member :position',
            'famliypersons.*.img.mimes'                     => 'Image must be a jpg, jpeg or png file for member :position',
            'famliypersons.*.img.max'                       => 'Image must not be greater than 2MB for member :position',
        ]);

        if ($validator->fails()) {
            return $this->successresponse(422, 'message', $validator->errors()->first());
        }

        // ── 2. Main member rules ─────────────────────────────────────────
        $mainMembers = array_filter($request->famliypersons, fn($p) => ($p['main_family_member'] ?? 0) == 1);

        if (count($mainMembers) == 0) {
            return $this->successresponse(422, 'message', 'Main family member is required');
        }
        if (count($mainMembers) > 1) {
            return $this->successresponse(422, 'message', 'Only one main family member is allowed');
        }

        // ── 3. Uniqueness checks ─────────────────────────────────────────
        $seenMemberIds = [];
        $memberIdAdmin = $this->hasMemberIdSettingsPermission('edit');
        foreach ($request->famliypersons as $index => $person) {
            $position = $index + 1;

            if (User::where('email', $person['email'])->where('is_deleted', 0)->exists()) {
                return $this->successresponse(422, 'message', "Email already exists for family member {$position}");
            }

            // Admin-provided member_id must be unique (and unique within the batch)
            $manualMemberId = trim((string) ($person['member_id'] ?? ''));
            if ($manualMemberId !== '' && $memberIdAdmin) {
                if (strlen($manualMemberId) > 30) {
                    return $this->successresponse(422, 'message', 'member_id must be 30 characters or less.');
                }
                if (isset($seenMemberIds[$manualMemberId]) ||
                    $this->familyPersonModel::where('member_id', $manualMemberId)->exists()) {
                    return $this->successresponse(422, 'message', "{$manualMemberId} is already used.");
                }
                $seenMemberIds[$manualMemberId] = true;
            }

            if (($person['main_family_member'] ?? 0) == 1) {
                $lifetimeNo = $this->blankToNull($person['lifetime_member_no'] ?? null);
                $receiptNo  = $this->blankToNull($person['receipt_number'] ?? null);

                if ($lifetimeNo !== null &&
                    $this->memberModel::where('lifetime_member_no', $lifetimeNo)->where('is_deleted', 0)->exists()) {
                    return $this->successresponse(422, 'message', "Lifetime member number already exists for main family member");
                }
                if ($receiptNo !== null &&
                    $this->memberModel::where('receipt_number', $receiptNo)->where('is_deleted', 0)->exists()) {
                    return $this->successresponse(422, 'message', "Receipt number already exists for main family member");
                }
            }
        }

        // ── 4. Save ──────────────────────────────────────────────────────
        DB::connection('dynamic_connection')->beginTransaction();
        DB::beginTransaction();

        try {
            $main = array_values($mainMembers)[0];
            $mainFullName = $this->buildFullName(
                $main['first_name'] ?? '',
                $main['last_name'] ?? '',
                $main['grandfather_name'] ?? '',
                $main['surname'] ?? '',
                $main['gender'] ?? null
            );

            $family = $this->familyModel::create([
                'mainFamilyMemberFullName' => $mainFullName,
                'familyPersonIds'          => null,
                'mainFamilyPersonId'       => null,
                'created_by'               => $this->userId,
            ]);

            $stringFields = [
                'first_name', 'last_name', 'surname', 'email', 'mobile',
                'address_house_no_building_name', 'address_landmark', 'address_area',
                'marital_status', 'gender', 'job_role', 'company_name',
                'company_house_no_building_name', 'company_landmark', 'company_area',
                'business_intro', 'services', 'seo_keywords', 'shakh',
                'work_type', 'retired_title', 'retired_description',
                'study_level', 'study_institute', 'study_course', 'study_year',
                'education', 'blood_type', 'grandfather_name', 'willing_to_donate',
            ];
            $intFields = [
                'dob', 'age',
                'address_country_id', 'address_state_id', 'address_city_id', 'address_pincode',
                'company_country_id', 'company_state_id', 'company_city_id', 'company_pincode',
                'business_category', 'business_subcategory', 'shakh_id',
            ];

            $familyPersonIds = [];

            foreach ($request->famliypersons as $index => $familyPerson) {

                $personData = [
                    'family_id'          => $family->id,
                    'main_family_member' => (int) ($familyPerson['main_family_member'] ?? 0),
                    'relationship_id'    => $this->blankToNull($familyPerson['relationship_id'] ?? null) ?? 0, // NOT NULL column
                    'created_by'         => $this->userId,
                ];

                foreach (array_merge($stringFields, $intFields) as $field) {
                    // willing_to_donate: keep saved value when the field is
                    // not in the request; only an explicitly sent empty/null
                    // clears it (array_key_exists, not ??)
                    if ($field === 'willing_to_donate' && !array_key_exists($field, $familyPerson)) {
                        continue;
                    }
                    $personData[$field] = $this->blankToNull($familyPerson[$field] ?? null);
                }

                $personData = $this->resolveShakhFields($familyPerson, $personData);

                // grandfather_name is men-only
                if (mb_strtolower((string) ($personData['gender'] ?? '')) !== 'male') {
                    $personData['grandfather_name'] = null;
                }

                $personData['full_name'] = $this->buildFullName(
                    $familyPerson['first_name'] ?? '',
                    $familyPerson['last_name'] ?? '',
                    $personData['grandfather_name'] ?? '',
                    $familyPerson['surname'] ?? '',
                    $familyPerson['gender'] ?? null
                );

                // Admin-provided member_id (already validated above; ignored for non-admins)
                $manualMemberId = trim((string) ($familyPerson['member_id'] ?? ''));
                if ($manualMemberId !== '' && $memberIdAdmin) {
                    $personData['member_id'] = $manualMemberId;
                }

                $familyPersonstore = $this->familyPersonModel::create($personData);
                $familyPersonIds[] = (string) $familyPersonstore->id;

                $isMain = $familyPersonstore->main_family_member == 1;

                if ($isMain) {
                    $lifetimeNo = $this->blankToNull($familyPerson['lifetime_member_no'] ?? null);
                    $receiptNo  = $this->blankToNull($familyPerson['receipt_number'] ?? null);

                    $this->familyModel::where('id', $family->id)
                        ->update(['mainFamilyPersonId' => $familyPersonstore->id]);

                    $this->memberModel::create([
                        'family_id'          => $familyPersonstore->family_id,
                        'family_person_id'   => $familyPersonstore->id,
                        'lifetime_member_no' => $lifetimeNo,
                        'receipt_number'     => $receiptNo,
                        'status'             => ($lifetimeNo !== null && $receiptNo !== null) ? 1 : 0,
                        'created_by'         => $this->userId,
                    ]);
                }

                // Main member -> role_permissions 2, others -> 1
                $roleId = $isMain ? 2 : 1;
                $rp     = userrolepermission::where('id', $roleId)->first();

                $user = User::create([
                    'firstname'        => $familyPersonstore->first_name,
                    'lastname'         => $familyPersonstore->last_name,
                    'role'             => 3,
                    'email'            => $familyPersonstore->email,
                    'password'         => Hash::make($familyPersonstore->email),
                    'contact_no'       => $familyPersonstore->mobile,
                    'country_id'       => $familyPersonstore->address_country_id,
                    'state_id'         => $familyPersonstore->address_state_id,
                    'city_id'          => $familyPersonstore->address_city_id,
                    'pincode'          => $familyPersonstore->address_pincode,
                    'role_permissions' => $roleId,
                    'pass_token'       => Str::random(40),
                    'company_id'       => $this->companyId,
                    'family_person_id' => $familyPersonstore->id,
                    'created_by'       => $this->userId,
                ]);

                $this->user_permissionModel::create([
                    'user_id'    => $user->id,
                    'rp'         => $rp->role_permissions,
                    'created_by' => $this->userId,
                ]);

                $this->storeFamilyPersonImage($request->file("famliypersons.{$index}.img"), $user);
            }

            $this->familyModel::where('id', $family->id)
                ->update(['familyPersonIds' => json_encode($familyPersonIds)]);

            DB::connection('dynamic_connection')->commit();
            DB::commit();

            return $this->successresponse(200, 'message', 'Family and family persons created successfully', 'family', $this->familyPayload($family));

        } catch (\Throwable $e) {
            DB::connection('dynamic_connection')->rollBack();
            DB::rollBack();
            Log::error('familyStore failed: ' . $e->getMessage());
            return $this->successresponse(500, 'message', 'Something went wrong while saving family');
        }
    }
    /**
     * POST /api/family/addmember — the family head adds a member to their
     * own family (admins may add to any family via family_id).
     * Creates the family_person + a member login whose first password comes
     * from the app; that account must set its own password at first login
     * (must_change_password = 1).
     */
    public function addFamilyMember(Request $request)
    {
        $myFpId = User::where('id', $this->userId)->value('family_person_id');
        $myPerson = $myFpId ? $this->familyPersonModel::find($myFpId) : null;
        $isAdmin = $this->isAppAdmin();
        $isHead = $myPerson && (int) $myPerson->main_family_member === 1;

        if (!$isAdmin && !$isHead) {
            return $this->successresponse(403, 'message', 'Only the family head or an admin can add a member.');
        }

        $validator = Validator::make($request->all(), [
            'family_id'       => 'nullable|integer',
            'first_name'      => 'required|string|max:255',
            'last_name'       => 'nullable|string|max:255',
            'grandfather_name'=> 'nullable|string|max:255',
            'surname'         => 'required|string|max:255',
            'relationship_id' => 'required|integer',
            'mobile'          => 'required|digits:10',
            'email'           => 'nullable|email',
            'password'        => 'required|string|min:6',
            'dob'             => 'nullable|date',
            'gender'          => 'nullable|string|max:20',
            'shakh_id'        => 'nullable|integer',
            'blood_type'      => 'nullable|in:A+,A-,B+,B-,AB+,AB-,O+,O-',
            'work_type'       => 'nullable|in:job,business,homemaker,retired,student,farmer,none',
            'willing_to_donate' => 'nullable|in:0,1',
        ]);
        if ($validator->fails()) {
            return $this->successresponse(422, 'message', $validator->errors()->first());
        }

        // head is locked to their own family; admin may pass family_id
        $familyId = ($isAdmin && $request->filled('family_id'))
            ? (int) $request->family_id
            : (int) ($myPerson->family_id ?? 0);

        if (!$isAdmin && $myPerson && (int) $myPerson->family_id !== $familyId) {
            return $this->successresponse(403, 'message', 'You can only add members to your own family.');
        }

        $family = $this->familyModel::where('id', $familyId)->where('is_deleted', 0)->first();
        if (!$family) {
            return $this->successresponse(404, 'message', 'Family not found');
        }

        $email = $this->blankToNull($request->email) ?: ($request->mobile . '@gmail.com');

        $emailUsed = User::where('email', $email)->where('is_deleted', 0)->exists()
            || $this->familyPersonModel::where('email', $email)->where('is_deleted', 0)->exists();
        if ($emailUsed) {
            return $this->successresponse(422, 'message', 'This email is already in use.');
        }

        DB::connection('dynamic_connection')->beginTransaction();
        DB::beginTransaction();
        try {
            $gender = $this->blankToNull($request->gender);
            $personData = [
                'family_id'          => $family->id,
                'main_family_member' => 0,
                'relationship_id'    => $request->relationship_id ?? 0,
                'first_name'         => $this->blankToNull($request->first_name),
                'last_name'          => $this->blankToNull($request->last_name),
                'surname'            => $this->blankToNull($request->surname),
                'grandfather_name'   => mb_strtolower((string) $gender) === 'male'
                    ? $this->blankToNull($request->grandfather_name) : null,
                'email'              => $email,
                'mobile'             => $request->mobile,
                'gender'             => $gender,
                'dob'                => $this->blankToNull($request->dob),
                'shakh_id'           => $this->blankToNull($request->shakh_id),
                'blood_type'         => $this->blankToNull($request->blood_type),
                'work_type'          => $this->blankToNull($request->work_type),
                'willing_to_donate'  => array_key_exists('willing_to_donate', $request->all())
                    ? $this->blankToNull($request->willing_to_donate) : null,
                'created_by'         => $this->userId,
            ];
            $personData['full_name'] = $this->buildFullName(
                $personData['first_name'] ?? '',
                $personData['last_name'] ?? '',
                $personData['grandfather_name'] ?? '',
                $personData['surname'] ?? '',
                $gender
            );

            $person = $this->familyPersonModel::create($personData);

            $rp = userrolepermission::where('id', 1)->first();
            $user = User::create([
                'firstname'             => $person->first_name,
                'lastname'              => $person->last_name,
                'role'                  => 3,
                'email'                 => $email,
                'password'              => Hash::make($request->password),
                'contact_no'            => $request->mobile,
                'role_permissions'      => 1,
                'pass_token'            => Str::random(40),
                'company_id'            => $this->companyId,
                'family_person_id'      => $person->id,
                'must_change_password'  => 1,
                'is_active'             => 1,
                'created_by'            => $this->userId,
            ]);

            if ($rp) {
                $this->user_permissionModel::create([
                    'user_id'    => $user->id,
                    'rp'         => $rp->role_permissions,
                    'created_by' => $this->userId,
                ]);
            }

            // link the person into the family list
            $ids = json_decode($family->familyPersonIds ?? '[]', true) ?: [];
            $ids[] = (string) $person->id;
            $family->update([
                'familyPersonIds' => json_encode(array_values(array_unique($ids))),
                'updated_by'      => $this->userId,
            ]);

            DB::connection('dynamic_connection')->commit();
            DB::commit();

            $person = $this->familyPersonModel::with('shakhMaster')->find($person->id);
            return $this->successresponse(200, 'message', 'Family member added successfully', 'data', $person);
        } catch (\Throwable $e) {
            DB::connection('dynamic_connection')->rollBack();
            DB::rollBack();
            Log::error('addFamilyMember failed: ' . $e->getMessage());
            return $this->successresponse(500, 'message', 'Something went wrong while adding the member');
        }
    }

    // load business categories for family person
    /**
     * GET /api/birthdays/today — members whose birthday falls today
     * (Asia/Kolkata). 29 Feb birthdays are listed on 28 Feb in non-leap
     * years. Persons with show_birthday = false are never announced.
     */
    public function birthdaysToday(Request $request)
    {
        $today = \Carbon\Carbon::now('Asia/Kolkata');
        $month = $today->month;
        $days  = [$today->day];
        if (!$today->isLeapYear() && $month === 2 && $today->day === 28) {
            $days[] = 29;
        }

        $personsQuery = $this->familyPersonModel::where('is_deleted', 0)
            ->whereNotNull('dob')
            ->whereMonth('dob', $month)
            ->whereIn(\DB::raw('DAY(dob)'), $days);

        // review-account family birthdays stay invisible to real members
        $reviewPersonIds = $this->reviewFamilyPersonIds();
        if ($this->isReviewAccountUser()) {
            $personsQuery->whereIn('id', $reviewPersonIds);
        } elseif (!empty($reviewPersonIds) && !$this->isModeratorOrAdmin()) {
            $personsQuery->whereNotIn('id', $reviewPersonIds);
        }

        $pending = $this->hiddenPendingPersonIds();
        if (!empty($pending)) {
            $personsQuery->whereNotIn('id', $pending);
        }

        $persons = $personsQuery
            ->select('id', 'family_id', 'full_name', 'mobile')
            ->get();

        if ($persons->isEmpty()) {
            return response()->json(['status' => 200, 'data' => []]);
        }

        // drop persons whose login user turned show_birthday off
        $hiddenIds = [];
        if (\Schema::connection('dynamic_connection')->hasTable('user_notification_settings')) {
            $hiddenIds = \DB::table($this->masterdbname . '.users')
                ->join(
                    \DB::raw('`' . \DB::connection('dynamic_connection')->getDatabaseName() . '`.user_notification_settings as uns'),
                    'uns.user_id', '=', 'users.id'
                )
                ->where('uns.show_birthday', 0)
                ->whereIn('users.family_person_id', $persons->pluck('id')->all())
                ->pluck('users.family_person_id')
                ->all();
        }
        $persons = $persons->reject(fn($p) => in_array($p->id, $hiddenIds))->values();

        // photo from the linked app user, same as the family list
        $userImages = \DB::table($this->masterdbname . '.users')
            ->where('company_id', $this->companyId)
            ->whereIn('family_person_id', $persons->pluck('id')->all())
            ->pluck('img', 'family_person_id');

        $data = $persons->map(function ($p) use ($userImages) {
            return [
                'family_person_id' => $p->id,
                'family_id'        => $p->family_id,
                'name'             => $p->full_name,
                'img'              => $userImages[$p->id] ?? null,
                'mobile'           => $p->mobile,
            ];
        })->values();

        return response()->json(['status' => 200, 'data' => $data]);
    }

    public function loadbusinesscategory(){
        $businesscategories = $this->businesscategoryModel::where('is_deleted',0)->get();
        if($businesscategories->isEmpty()){
            return $this->successresponse(404, 'message', 'No business categories found');
        }
        return $this->successresponse(200, 'businesscategories', $businesscategories);
    }
    // load business subcategories for family person
    public function loadbusinesssubcategory($categoryId){
        $businesssubcategories = $this->businesssubcategoryModel::where('is_deleted',0)->where('category_id',$categoryId)->get();
        if($businesssubcategories->isEmpty()){
            return $this->successresponse(404, 'message', 'No business subcategories found');
        }
        return $this->successresponse(200, 'businesssubcategories', $businesssubcategories);
    }
    // load relations for family person
    public function loadrelation(){
        $relations = $this->familyrelationModel::where('is_deleted',0)->get();
        if($relations->isEmpty()){
            return $this->successresponse(404, 'message', 'No relations found');
        }
        return $this->successresponse(200, 'relations', $relations);
    }
    // family show with all family persons and user details
    public function familyShow($id)
    {
        if ($this->rp['societymodule']['familymembers']['view'] != 1) {
            return $this->successresponse(500, 'message', 'You are Unauthorized');
        }

        $family = $this->familyModel::where('id', $id)->first();

        if (!$family) {
            return $this->successresponse(404, 'message', 'Family not found');
        }

        // review-account sample family is visible only to that account and admins;
        // the review account can open only its own family
        $isReview = $this->isReviewAccountUser();
        if ($isReview ? !in_array((int) $id, $this->reviewFamilyIds(), true)
            : (!$this->isModeratorOrAdmin() && in_array((int) $id, $this->reviewFamilyIds(), true))) {
            return $this->successresponse(404, 'message', 'Family not found');
        }

        // families whose head still owes first-login setup are hidden from members
        if (in_array((int) ($family->mainFamilyPersonId ?? 0), $this->hiddenPendingPersonIds(), true)) {
            return $this->successresponse(404, 'message', 'Family not found');
        }

       $familyPersons = $this->familyPersonModel
        ::leftJoin('business_sub_category as bsc', 'bsc.id', '=', 'family_person.business_subcategory')
        ->leftJoin('business_category as bc', 'bc.id', '=', 'family_person.business_category')

        ->leftJoin($this->masterdbname.'.country as company_country', 'company_country.id', '=', 'family_person.company_country_id')
        ->leftJoin($this->masterdbname.'.country as address_country', 'address_country.id', '=', 'family_person.address_country_id')

        ->leftJoin($this->masterdbname.'.state as company_state', 'company_state.id', '=', 'family_person.company_state_id')
        ->leftJoin($this->masterdbname.'.state as address_state', 'address_state.id', '=', 'family_person.address_state_id')

        ->leftJoin($this->masterdbname.'.city as company_city', 'company_city.id', '=', 'family_person.company_city_id')
        ->leftJoin($this->masterdbname.'.city as address_city', 'address_city.id', '=', 'family_person.address_city_id')
        ->leftJoin($this->masterdbname.'.users as fp_user', function ($join) {
            $join->on('fp_user.family_person_id', '=', 'family_person.id')
                ->where('fp_user.is_deleted', 0);
        })

        ->where('family_person.family_id', $id)
        ->where('family_person.is_deleted', 0)

        ->select(
            'family_person.*',
            'fp_user.img',
            'bsc.name as business_subcategory_name',
            'bc.name as business_category_name',

            'company_country.country_name as company_country_name',
            'address_country.country_name as address_country_name',

            'company_state.state_name as company_state_name',
            'address_state.state_name as address_state_name',

            'company_city.city_name as company_city_name',
            'address_city.city_name as address_city_name'
        )
        ->with('shakhMaster')
        ->get()
        ->each(function ($person) {
            $person->image_url = $person->img ? url('uploads/' . $person->img) : null;
        });

        $familydata = [
            'familydetails' => $family,
            'familyPersons' => $familyPersons
        ];

        return $this->successresponse(200, 'family', $familydata);
    }
    // family edit with all family persons and user details
    public function familyEdit($id){
       if ($this->rp['societymodule']['familymembers']['edit'] != 1) {
            return $this->successresponse(500, 'message', 'You are Unauthorized');
        }

        $family = $this->familyModel::where('id', $id)->first();

        if (!$family) {
            return $this->successresponse(404, 'message', 'Family not found');
        }

        // review-account sample family is visible only to that account and admins;
        // the review account can open only its own family
        $isReview = $this->isReviewAccountUser();
        if ($isReview ? !in_array((int) $id, $this->reviewFamilyIds(), true)
            : (!$this->isModeratorOrAdmin() && in_array((int) $id, $this->reviewFamilyIds(), true))) {
            return $this->successresponse(404, 'message', 'Family not found');
        }

        // families whose head still owes first-login setup are hidden from members
        if (in_array((int) ($family->mainFamilyPersonId ?? 0), $this->hiddenPendingPersonIds(), true)) {
            return $this->successresponse(404, 'message', 'Family not found');
        }

        $familyPersons = $this->familyPersonModel
            ::with('shakhMaster')
            ->where('family_id', $id)
            ->where('is_deleted', 0)
            ->get();

        $userImages = User::whereIn('family_person_id', $familyPersons->pluck('id'))
            ->where('is_deleted', 0)
            ->pluck('img', 'family_person_id');

        $familyPersons->each(function ($person) use ($userImages) {
            $this->attachUserImage($person, $userImages[$person->id] ?? null);
        });

        $familydata = [
            'familydetails' => $family,
            'familyPersons' => $familyPersons
        ];

        return $this->successresponse(200, 'family', $familydata);
    }
    // family update with all family persons and user details
    // public function familyUpdate(Request $request)
    // {
    //     if ($this->rp['societymodule']['familymembers']['edit'] != 1) {
    //         return $this->successresponse(500, 'message', 'You are Unauthorized');
    //     }

    //     $validator = Validator::make($request->all(), [
    //         'family_id'             => 'required|integer',
    //         'famliypersons'         => 'required|array',
    //         'famliypersons.*.email' => 'required|email',
    //     ]);
    //     if ($validator->fails()) {
    //         return $this->successresponse(422, 'message', $validator->errors()->first());
    //     }

    //     // ── 1. Validate main-member rules ────────────────────────────────────────
    //     $mainMembers = array_filter($request->famliypersons, function ($person) {
    //         return isset($person['main_family_member']) && $person['main_family_member'] == 1;
    //     });

    //     if (count($mainMembers) == 0) {
    //         return $this->successresponse(422, 'message', 'Main family member is required');
    //     }
    //     if (count($mainMembers) > 1) {
    //         return $this->successresponse(422, 'message', 'Only one main family member is allowed');
    //     }

    //     // ── 2. Validate email, lifetime_member_no & receipt_number uniqueness ────
    //     foreach ($request->famliypersons as $index => $person) {

    //         // Email uniqueness check
    //         if (isset($person['email']) && !empty($person['email'])) {
    //             $checkEmail = User::where('email', $person['email'])
    //                 ->where('is_deleted', 0)
    //                 ->when(!empty($person['family_person_id']), function ($q) use ($person) {
    //                     $q->where('family_person_id', '!=', $person['family_person_id']);
    //                 })
    //                 ->exists();
    //             if ($checkEmail) {
    //                 return $this->successresponse(422, 'message', "Email already exists for family member at index {$index}");
    //             }
    //         }

    //         if (isset($person['main_family_member']) && $person['main_family_member'] == 1) {

    //             if ($person['lifetime_member_no'] !== null && $person['lifetime_member_no'] !== '') {
    //                 $checkLifetime = $this->memberModel::where('lifetime_member_no', $person['lifetime_member_no'])
    //                     ->where('is_deleted', 0)
    //                     ->when(!empty($person['family_person_id']), function ($q) use ($person) {
    //                         $q->where('family_person_id', '!=', $person['family_person_id']);
    //                     })
    //                     ->first();
    //                 if ($checkLifetime) {
    //                     return $this->successresponse(422, 'message', "Lifetime member number already exists for main family member at index {$index}");
    //                 }
    //             }

    //             if ($person['receipt_number'] !== null && $person['receipt_number'] !== '') {
    //                 $checkReceipt = $this->memberModel::where('receipt_number', $person['receipt_number'])
    //                     ->where('is_deleted', 0)
    //                     ->when(!empty($person['family_person_id']), function ($q) use ($person) {
    //                         $q->where('family_person_id', '!=', $person['family_person_id']);
    //                     })
    //                     ->first();
    //                 if ($checkReceipt) {
    //                     return $this->successresponse(422, 'message', "Receipt number already exists for main family member at index {$index}");
    //                 }
    //             }
    //         }
    //     }

    //     // ── 3. Load existing family ───────────────────────────────────────────────
    //     $family = $this->familyModel::where('id', $request->family_id)->first();
    //     if (!$family) {
    //         return $this->successresponse(422, 'message', 'Family not found');
    //     }

    //     // ── 4. Soft-delete persons & users removed from the list ─────────────────
    //     $incomingPersonIds = array_filter(
    //         array_column($request->famliypersons, 'family_person_id')
    //     );

    //     $removedPersonIds = $this->familyPersonModel::where('family_id', $request->family_id)
    //         ->whereNotIn('id', $incomingPersonIds)
    //         ->pluck('id');

    //     if ($removedPersonIds->isNotEmpty()) {
    //         $this->familyPersonModel::whereIn('id', $removedPersonIds)
    //             ->update(['is_deleted' => 1, 'updated_by' => $this->userId]);

    //         User::whereIn('family_person_id', $removedPersonIds)
    //             ->update(['is_deleted' => 1, 'updated_by' => $this->userId]);
    //     }

    //     // ── 5. Build main member full name ────────────────────────────────────────
    //     $hasMainMember = array_values($mainMembers)[0];
    //     $mainMemberFullName = trim(
    //         ($hasMainMember['first_name'] ?? '') . ' ' .
    //         ($hasMainMember['last_name']  ?? '') . ' ' .
    //         ($hasMainMember['surname']    ?? '')
    //     );

    //     $familyPersonIds    = [];
    //     $mainFamilyPersonId = null;
    //     $karobaripersonids  = $this->karobarimemberModel::where('is_deleted', 0)->get()->pluck('familyPersonId')->toArray();
    //     // ── 6. Loop through each person ───────────────────────────────────────────
    //     foreach ($request->famliypersons as $familyPerson) {
            
    //         // ★ Fix: integer fields use null, string fields use null too
    //         $personData = [
    //             'family_id'                        => $family->id,
    //             'first_name'                       => $familyPerson['first_name'] ?? null,
    //             'last_name'                        => $familyPerson['last_name'] ?? null,
    //             'surname'                          => $familyPerson['surname'] ?? null,
    //             'full_name'                        => trim(($familyPerson['first_name'] ?? '') . ' ' . ($familyPerson['last_name'] ?? '') . ' ' . ($familyPerson['surname'] ?? '')),
    //             'dob'                              => !empty($familyPerson['dob']) ? $familyPerson['dob'] : null,
    //             'age'                              => !empty($familyPerson['age']) ? $familyPerson['age'] : null,
    //             'email'                            => $familyPerson['email'] ?? null,
    //             'mobile'                           => $familyPerson['mobile'] ?? null,
    //             'address_house_no_building_name'   => $familyPerson['address_house_no_building_name'] ?? null,
    //             'address_landmark'                 => $familyPerson['address_landmark'] ?? null,
    //             'address_area'                     => $familyPerson['address_area'] ?? null,
    //             'address_country_id'               => !empty($familyPerson['address_country_id']) ? $familyPerson['address_country_id'] : null,
    //             'address_state_id'                 => !empty($familyPerson['address_state_id']) ? $familyPerson['address_state_id'] : null,
    //             'address_city_id'                  => !empty($familyPerson['address_city_id']) ? $familyPerson['address_city_id'] : null,
    //             'address_pincode'                  => !empty($familyPerson['address_pincode']) ? $familyPerson['address_pincode'] : null,
    //             'marital_status'                   => $familyPerson['marital_status'] ?? null,
    //             'gender'                           => $familyPerson['gender'] ?? null,
    //             'job_role'                         => $familyPerson['job_role'] ?? null,
    //             'company_name'                     => $familyPerson['company_name'] ?? null,
    //             'company_house_no_building_name'   => $familyPerson['company_house_no_building_name'] ?? null,
    //             'company_landmark'                 => $familyPerson['company_landmark'] ?? null,
    //             'company_area'                     => $familyPerson['company_area'] ?? null,
    //             'company_country_id'               => !empty($familyPerson['company_country_id']) ? $familyPerson['company_country_id'] : null,
    //             'company_state_id'                 => !empty($familyPerson['company_state_id']) ? $familyPerson['company_state_id'] : null,
    //             'company_city_id'                  => !empty($familyPerson['company_city_id']) ? $familyPerson['company_city_id'] : null,
    //             'company_pincode'                  => !empty($familyPerson['company_pincode']) ? $familyPerson['company_pincode'] : null,
    //             'business_intro'                   => $familyPerson['business_intro'] ?? null,
    //             'services'                         => $familyPerson['services'] ?? null,
    //             'seo_keywords'                     => $familyPerson['seo_keywords'] ?? null,
    //             'business_category'                => !empty($familyPerson['business_category']) ? $familyPerson['business_category'] : null,
    //             'business_subcategory'             => !empty($familyPerson['business_subcategory']) ? $familyPerson['business_subcategory'] : null,
    //             'main_family_member'               => $familyPerson['main_family_member'] ?? 0,
    //             'relationship_id'                  => !empty($familyPerson['relationship_id']) ? $familyPerson['relationship_id'] : null,
    //             'shakh'                            => $familyPerson['shakh'] ?? null,
    //             'updated_by'                       => $this->userId,
    //         ];

    //         // ── Existing person → UPDATE ──────────────────────────────────────────
    //         if (!empty($familyPerson['family_person_id'])) {
    //             $isKarobari = in_array($familyPerson['family_person_id'], $karobaripersonids);
    //             $familyPersonstore = $this->familyPersonModel::where('id', $familyPerson['family_person_id'])
    //                 ->where('family_id', $family->id)
    //                 ->first();

    //             if (!$familyPersonstore) {
    //                 return $this->successresponse(422, 'message', "Family person not found for family_person_id {$familyPerson['family_person_id']}");
    //             }

    //             $familyPersonstore->update($personData);

    //             // Update linked User record
    //             $user = User::where('family_person_id', $familyPersonstore->id)->first();
    //             if ($user) {
    //                 $user->update([
    //                     'firstname'        => $familyPersonstore->first_name,
    //                     'lastname'         => $familyPersonstore->last_name,
    //                     'email'            => $familyPersonstore->email,
    //                     'contact_no'       => $familyPersonstore->mobile,
    //                     'country_id'       => $familyPersonstore->address_country_id,
    //                     'state_id'         => $familyPersonstore->address_state_id,
    //                     'city_id'          => $familyPersonstore->address_city_id,
    //                     'pincode'          => $familyPersonstore->address_pincode,
    //                     'role_permissions' => $isKarobari ? 3 : ($familyPersonstore->main_family_member == 1 ? 2 : 1),
    //                     'updated_by'       => $this->userId,
    //                 ]);
                    
    //                 $rp = userrolepermission::where('id', $user->role_permissions)->first();
    //                 if ($rp) {
    //                     $user_rp = $rp->role_permissions;
    //                     $this->user_permissionModel::updateOrCreate([
    //                         'user_id' => $user->id,
    //                     ], [
    //                         'rp' => $user_rp,
    //                         'created_by' => $this->userId
    //                     ]);
    //                 }
    //             }
    //             // ★ Member record: update or create, restore if soft-deleted
    //             $isMain         = $familyPersonstore->main_family_member == 1;
    //             $existingMember = $this->memberModel::where('family_person_id', $familyPersonstore->id)->first();

    //             $memberData = [
    //                 'family_id'          => $familyPersonstore->family_id,
    //                 'family_person_id'   => $familyPersonstore->id,
    //                 'lifetime_member_no' => $familyPerson['lifetime_member_no'] ?? null,
    //                 'receipt_number'     => $familyPerson['receipt_number'] ?? null,
    //                 'status'             => (!empty($familyPerson['lifetime_member_no']) && !empty($familyPerson['receipt_number'])) ? 1 : 0,
    //                 'is_deleted'         => $isMain ? 0 : 1,  // restore if was deleted
    //                 'updated_by'         => $this->userId,
    //             ];

    //             if ($existingMember) {
    //                 $existingMember->update($memberData);
    //             } else if ($isMain) {
    //                 $memberData['created_by'] = $this->userId;
    //                 $this->memberModel::create($memberData);
    //             }

    //         // ── New person → CREATE ───────────────────────────────────────────────
    //         } else {

    //             $personData['created_by'] = $this->userId;
    //             $familyPersonstore        = $this->familyPersonModel::create($personData);
    //             $passwordtoken            = Str::random(40);

    //             // Create member record only for main member
    //             if ($familyPersonstore->main_family_member == 1) {
    //                 $this->memberModel::create([
    //                     'family_id'          => $familyPersonstore->family_id,
    //                     'family_person_id'   => $familyPersonstore->id,
    //                     'lifetime_member_no' => $familyPerson['lifetime_member_no'] ?? null,
    //                     'receipt_number'     => $familyPerson['receipt_number'] ?? null,
    //                     'status'             => (!empty($familyPerson['lifetime_member_no']) && !empty($familyPerson['receipt_number'])) ? 1 : 0,
    //                     'is_deleted'         => 0,
    //                     'created_by'         => $this->userId,
    //                 ]);
    //             }

    //             // Create User
    //             $user = User::create([
    //                 'firstname'        => $familyPersonstore->first_name,
    //                 'lastname'         => $familyPersonstore->last_name,
    //                 'role'             => 3,
    //                 'email'            => $familyPersonstore->email,
    //                 'password'         => Hash::make($familyPersonstore->email),
    //                 'contact_no'       => $familyPersonstore->mobile,
    //                 'country_id'       => $familyPersonstore->address_country_id,
    //                 'state_id'         => $familyPersonstore->address_state_id,
    //                 'city_id'          => $familyPersonstore->address_city_id,
    //                 'pincode'          => $familyPersonstore->address_pincode,
    //                 'role_permissions' => $familyPersonstore->main_family_member == 1 ? 2 : 1,
    //                 'pass_token'       => $passwordtoken,
    //                 'company_id'       => $this->companyId,
    //                 'family_person_id' => $familyPersonstore->id,
    //                 'created_by'       => $this->userId,
    //             ]);
    //             $rp = userrolepermission::where('id', $user->role_permissions)->first();
    //             $user_rp = $rp->role_permissions;
    //             $userrp = $this->user_permissionModel::updateOrCreate([
    //                 'user_id' => $user->id,
    //             ], [
    //                 'rp' => $user_rp,
    //                 'created_by' => $this->userId
    //             ]);
    //         }

    //         $familyPersonIds[] = (string) $familyPersonstore->id;

    //         if ($familyPersonstore->main_family_member == 1) {
    //             $mainFamilyPersonId = $familyPersonstore->id;
    //         }
    //     }

    //     // ── 7. Update family header ───────────────────────────────────────────────
    //     $this->familyModel::where('id', $family->id)->update([
    //         'mainFamilyMemberFullName' => $mainMemberFullName,
    //         'familyPersonIds'          => json_encode($familyPersonIds),
    //         'mainFamilyPersonId'       => $mainFamilyPersonId,
    //         'updated_by'               => $this->userId,
    //     ]);

    //     return $this->successresponse(200, 'message', 'Family and family persons updated successfully');
    // }
    public function familyUpdate(Request $request)
    {
        if (!$this->isAppAdmin()) {
            return $this->successresponse(500, 'message', 'You are Unauthorized');
        }

        // ── 1. Validation ────────────────────────────────────────────────
        $validator = Validator::make($request->all(), [
            'family_id'                             => 'required|integer',
            'famliypersons'                         => 'required|array|min:1',
            'famliypersons.*.family_person_id'      => 'nullable|integer',
            'famliypersons.*.first_name'            => 'required|string|max:255',
            'famliypersons.*.email'                 => 'required|email|distinct',
            'famliypersons.*.main_family_member'    => 'required|in:0,1',
            'famliypersons.*.relationship_id'       => 'required_if:famliypersons.*.main_family_member,0|nullable|integer',
            'famliypersons.*.dob'                   => 'nullable|date',
            'famliypersons.*.age'                   => 'nullable|integer|min:0|max:150',
            'famliypersons.*.address_pincode'       => 'nullable|integer',
            'famliypersons.*.company_pincode'       => 'nullable|integer',
            'famliypersons.*.shakh_id'              => 'nullable|integer',
            'famliypersons.*.work_type'             => 'nullable|in:job,business,homemaker,retired,student,farmer,none',
            'famliypersons.*.retired_title'         => 'nullable|string|max:255',
            'famliypersons.*.retired_description'   => 'nullable|string',
            'famliypersons.*.study_level'           => 'nullable|in:school,college',
            'famliypersons.*.study_institute'       => 'nullable|string|max:255',
            'famliypersons.*.study_course'          => 'nullable|string|max:255',
            'famliypersons.*.study_year'            => 'nullable|string|max:255',
            'famliypersons.*.education'             => 'nullable|string|max:255',
            'famliypersons.*.blood_type'            => 'nullable|in:A+,A-,B+,B-,AB+,AB-,O+,O-',
            'famliypersons.*.grandfather_name'      => 'nullable|string|max:255',
            'famliypersons.*.willing_to_donate'     => 'nullable|in:0,1',
            'famliypersons.*.img'                   => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ], [
            'family_id.required'                            => 'Family id is required',
            'family_id.integer'                             => 'Family id must be a number',
            'famliypersons.required'                        => 'Family persons are required',
            'famliypersons.array'                           => 'Family persons must be an array',
            'famliypersons.*.first_name.required'           => 'First name is required for family member :position',
            'famliypersons.*.email.required'                => 'Email is required for family member :position',
            'famliypersons.*.email.email'                   => 'Email is invalid for family member :position',
            'famliypersons.*.email.distinct'                => 'Duplicate email found in the list (member :position)',
            'famliypersons.*.main_family_member.required'   => 'Main family member flag is required for member :position',
            'famliypersons.*.main_family_member.in'         => 'Main family member must be 0 or 1 (member :position)',
            'famliypersons.*.relationship_id.required_if'   => 'Relationship is required for family member :position',
            'famliypersons.*.dob.date'                      => 'Date of birth is invalid for member :position',
            'famliypersons.*.age.integer'                   => 'Age must be a number for member :position',
            'famliypersons.*.address_pincode.integer'       => 'Address pincode must be a number for member :position',
            'famliypersons.*.company_pincode.integer'       => 'Company pincode must be a number for member :position',
            'famliypersons.*.shakh_id.integer'              => 'Shakh id must be a number for member :position',
            'famliypersons.*.work_type.in'                  => 'Work type is invalid for member :position',
            'famliypersons.*.study_level.in'                => 'Study level is invalid for member :position',
            'famliypersons.*.img.image'                     => 'Image must be a jpg, jpeg or png file for member :position',
            'famliypersons.*.img.mimes'                     => 'Image must be a jpg, jpeg or png file for member :position',
            'famliypersons.*.img.max'                       => 'Image must not be greater than 2MB for member :position',
        ]);

        if ($validator->fails()) {
            return $this->successresponse(422, 'message', $validator->errors()->first());
        }

        // ── 2. Main member rules ─────────────────────────────────────────
        $mainMembers = array_filter($request->famliypersons, fn($p) => ($p['main_family_member'] ?? 0) == 1);

        if (count($mainMembers) == 0) {
            return $this->successresponse(422, 'message', 'Main family member is required');
        }
        if (count($mainMembers) > 1) {
            return $this->successresponse(422, 'message', 'Only one main family member is allowed');
        }

        // ── 3. Load existing family ──────────────────────────────────────
        $family = $this->familyModel::where('id', $request->family_id)->first();
        if (!$family) {
            return $this->successresponse(422, 'message', 'Family not found');
        }

        // ── 4. Uniqueness checks (ignore the person's own records) ───────
        $seenMemberIds = [];
        $memberIdAdmin = $this->hasMemberIdSettingsPermission('edit');
        foreach ($request->famliypersons as $index => $person) {
            $position = $index + 1;
            $personId = $this->blankToNull($person['family_person_id'] ?? null);

            $emailExists = User::where('email', $person['email'])
                ->where('is_deleted', 0)
                ->when($personId, fn($q) => $q->where('family_person_id', '!=', $personId))
                ->exists();

            if ($emailExists) {
                return $this->successresponse(422, 'message', "Email already exists for family member {$position}");
            }

            // Admin-provided member_id must be unique (excluding the person's own row)
            $manualMemberId = trim((string) ($person['member_id'] ?? ''));
            if ($manualMemberId !== '' && $memberIdAdmin) {
                if (strlen($manualMemberId) > 30) {
                    return $this->successresponse(422, 'message', 'member_id must be 30 characters or less.');
                }
                if (isset($seenMemberIds[$manualMemberId]) ||
                    $this->familyPersonModel::where('member_id', $manualMemberId)
                        ->when($personId, fn($q) => $q->where('id', '!=', $personId))
                        ->exists()) {
                    return $this->successresponse(422, 'message', "{$manualMemberId} is already used.");
                }
                $seenMemberIds[$manualMemberId] = true;
            }

            if (($person['main_family_member'] ?? 0) == 1) {
                $lifetimeNo = $this->blankToNull($person['lifetime_member_no'] ?? null);
                $receiptNo  = $this->blankToNull($person['receipt_number'] ?? null);

                if ($lifetimeNo !== null) {
                    $exists = $this->memberModel::where('lifetime_member_no', $lifetimeNo)
                        ->where('is_deleted', 0)
                        ->when($personId, fn($q) => $q->where('family_person_id', '!=', $personId))
                        ->exists();
                    if ($exists) {
                        return $this->successresponse(422, 'message', 'Lifetime member number already exists for main family member');
                    }
                }

                if ($receiptNo !== null) {
                    $exists = $this->memberModel::where('receipt_number', $receiptNo)
                        ->where('is_deleted', 0)
                        ->when($personId, fn($q) => $q->where('family_person_id', '!=', $personId))
                        ->exists();
                    if ($exists) {
                        return $this->successresponse(422, 'message', 'Receipt number already exists for main family member');
                    }
                }
            }
        }

        // ── 5. Save everything in one transaction ────────────────────────
        DB::connection('dynamic_connection')->beginTransaction();
        DB::beginTransaction();

        try {
            // 5a. Soft-delete persons, users and members removed from the list
            $incomingPersonIds = array_filter(array_column($request->famliypersons, 'family_person_id'));

            $removedPersonIds = $this->familyPersonModel::where('family_id', $family->id)
                ->where('is_deleted', 0)
                ->whereNotIn('id', $incomingPersonIds)
                ->pluck('id');

            if ($removedPersonIds->isNotEmpty()) {
                $this->familyPersonModel::whereIn('id', $removedPersonIds)
                    ->update(['is_deleted' => 1, 'updated_by' => $this->userId]);

                $this->memberModel::whereIn('family_person_id', $removedPersonIds)
                    ->update(['is_deleted' => 1, 'updated_by' => $this->userId]);

                User::whereIn('family_person_id', $removedPersonIds)
                    ->update(['is_deleted' => 1, 'updated_by' => $this->userId]);
            }

            // 5b. Main member full name
            $main = array_values($mainMembers)[0];
            $mainMemberFullName = $this->buildFullName(
                $main['first_name'] ?? '',
                $main['last_name'] ?? '',
                $main['grandfather_name'] ?? '',
                $main['surname'] ?? '',
                $main['gender'] ?? null
            );

            $stringFields = [
                'first_name', 'last_name', 'surname', 'email', 'mobile',
                'address_house_no_building_name', 'address_landmark', 'address_area',
                'marital_status', 'gender', 'job_role', 'company_name',
                'company_house_no_building_name', 'company_landmark', 'company_area',
                'business_intro', 'services', 'seo_keywords', 'shakh',
                'work_type', 'retired_title', 'retired_description',
                'study_level', 'study_institute', 'study_course', 'study_year',
                'education', 'blood_type', 'grandfather_name', 'willing_to_donate',
            ];
            $intFields = [
                'dob', 'age',
                'address_country_id', 'address_state_id', 'address_city_id', 'address_pincode',
                'company_country_id', 'company_state_id', 'company_city_id', 'company_pincode',
                'business_category', 'business_subcategory', 'shakh_id',
            ];

            $familyPersonIds    = [];
            $mainFamilyPersonId = null;
            $karobaripersonids  = $this->karobarimemberModel::where('is_deleted', 0)
                ->pluck('familyPersonId')->toArray();

            // 5c. Loop through each person
            foreach ($request->famliypersons as $index => $familyPerson) {

                $personData = [
                    'family_id'          => $family->id,
                    'main_family_member' => (int) ($familyPerson['main_family_member'] ?? 0),
                    'relationship_id'    => $this->blankToNull($familyPerson['relationship_id'] ?? null) ?? 0, // NOT NULL column
                    'updated_by'         => $this->userId,
                ];

                foreach (array_merge($stringFields, $intFields) as $field) {
                    // willing_to_donate: keep saved value when the field is
                    // not in the request; only an explicitly sent empty/null
                    // clears it (array_key_exists, not ??)
                    if ($field === 'willing_to_donate' && !array_key_exists($field, $familyPerson)) {
                        continue;
                    }
                    $personData[$field] = $this->blankToNull($familyPerson[$field] ?? null);
                }

                // ── Existing person: preserve new fields when not supplied ──
                $existingId = $this->blankToNull($familyPerson['family_person_id'] ?? null);
                if ($existingId) {
                    foreach ($this->newPersonFields() as $newField) {
                        if (!array_key_exists($newField, $familyPerson)) {
                            unset($personData[$newField]);
                        }
                    }
                }
                $personData = $this->resolveShakhFields($familyPerson, $personData);

                // grandfather_name is men-only
                if (mb_strtolower((string) ($personData['gender'] ?? '')) !== 'male') {
                    $personData['grandfather_name'] = null;
                }

                $personData['full_name'] = $this->buildFullName(
                    $familyPerson['first_name'] ?? '',
                    $familyPerson['last_name'] ?? '',
                    $personData['grandfather_name'] ?? '',
                    $familyPerson['surname'] ?? '',
                    $familyPerson['gender'] ?? null
                );

                // Admin-provided member_id (validated above; ignored for non-admins)
                $manualMemberId = trim((string) ($familyPerson['member_id'] ?? ''));
                if ($manualMemberId !== '' && $memberIdAdmin) {
                    $personData['member_id'] = $manualMemberId;
                }

                $lifetimeNo = $this->blankToNull($familyPerson['lifetime_member_no'] ?? null);
                $receiptNo  = $this->blankToNull($familyPerson['receipt_number'] ?? null);
                $memberStatus = ($lifetimeNo !== null && $receiptNo !== null) ? 1 : 0;

                $existingId = $this->blankToNull($familyPerson['family_person_id'] ?? null);

                // ── Existing person → UPDATE ─────────────────────────────
                if ($existingId) {
                    $familyPersonstore = $this->familyPersonModel::where('id', $existingId)
                        ->where('family_id', $family->id)
                        ->first();

                    if (!$familyPersonstore) {
                        throw new \RuntimeException("Family person not found for family_person_id {$existingId}");
                    }

                    // Review-account email is locked - keep the stored value
                    if (User::where('family_person_id', $familyPersonstore->id)
                        ->where('is_review', 1)->exists()) {
                        unset($personData['email']);
                    }

                    $familyPersonstore->memberIdManual = true;
                    $familyPersonstore->update($personData);

                    $isMain     = $familyPersonstore->main_family_member == 1;
                    $isKarobari = in_array($familyPersonstore->id, $karobaripersonids);
                    $roleId     = $isKarobari ? 3 : ($isMain ? 2 : 1);

                    // Linked user
                    $user = User::where('family_person_id', $familyPersonstore->id)->first();
                    if ($user) {
                        $user->update([
                            'firstname'        => $familyPersonstore->first_name,
                            'lastname'         => $familyPersonstore->last_name,
                            'email'            => $familyPersonstore->email,
                            'contact_no'       => $familyPersonstore->mobile,
                            'country_id'       => $familyPersonstore->address_country_id,
                            'state_id'         => $familyPersonstore->address_state_id,
                            'city_id'          => $familyPersonstore->address_city_id,
                            'pincode'          => $familyPersonstore->address_pincode,
                            'role_permissions' => $roleId,
                            'updated_by'       => $this->userId,
                        ]);

                        $rp = userrolepermission::where('id', $roleId)->first();
                        if ($rp) {
                            $this->user_permissionModel::updateOrCreate(
                                ['user_id' => $user->id],
                                ['rp' => $rp->role_permissions, 'created_by' => $this->userId]
                            );
                        }
                    }

                    // Member record: update, or create if main, restore if soft-deleted
                    $existingMember = $this->memberModel::where('family_person_id', $familyPersonstore->id)->first();

                    $memberData = [
                        'family_id'          => $familyPersonstore->family_id,
                        'family_person_id'   => $familyPersonstore->id,
                        'lifetime_member_no' => $lifetimeNo,
                        'receipt_number'     => $receiptNo,
                        'status'             => $memberStatus,
                        'is_deleted'         => $isMain ? 0 : 1,
                        'updated_by'         => $this->userId,
                    ];

                    if ($existingMember) {
                        $existingMember->update($memberData);
                    } elseif ($isMain || $lifetimeNo !== null || $receiptNo !== null) {
                        // create the members row whenever the person is the head
                        // or the admin supplied member numbers
                        $memberData['is_deleted'] = 0;
                        $memberData['created_by'] = $this->userId;
                        $this->memberModel::create($memberData);
                    }

                // ── New person → CREATE ──────────────────────────────────
                } else {
                    $personData['created_by'] = $this->userId;
                    $familyPersonstore = $this->familyPersonModel::create($personData);

                    $isMain = $familyPersonstore->main_family_member == 1;
                    $roleId = $isMain ? 2 : 1;

                    if ($isMain) {
                        $this->memberModel::create([
                            'family_id'          => $familyPersonstore->family_id,
                            'family_person_id'   => $familyPersonstore->id,
                            'lifetime_member_no' => $lifetimeNo,
                            'receipt_number'     => $receiptNo,
                            'status'             => $memberStatus,
                            'is_deleted'         => 0,
                            'created_by'         => $this->userId,
                        ]);
                    }

                    $user = User::create([
                        'firstname'        => $familyPersonstore->first_name,
                        'lastname'         => $familyPersonstore->last_name,
                        'role'             => 3,
                        'email'            => $familyPersonstore->email,
                        'password'         => Hash::make($familyPersonstore->email),
                        'contact_no'       => $familyPersonstore->mobile,
                        'country_id'       => $familyPersonstore->address_country_id,
                        'state_id'         => $familyPersonstore->address_state_id,
                        'city_id'          => $familyPersonstore->address_city_id,
                        'pincode'          => $familyPersonstore->address_pincode,
                        'role_permissions' => $roleId,
                        'pass_token'       => Str::random(40),
                        'company_id'       => $this->companyId,
                        'family_person_id' => $familyPersonstore->id,
                        'created_by'       => $this->userId,
                    ]);

                    $rp = userrolepermission::where('id', $roleId)->first();
                    $this->user_permissionModel::updateOrCreate(
                        ['user_id' => $user->id],
                        ['rp' => $rp->role_permissions, 'created_by' => $this->userId]
                    );
                }

                $this->storeFamilyPersonImage($request->file("famliypersons.{$index}.img"), $user ?? null);

                $familyPersonIds[] = (string) $familyPersonstore->id;

                if ($familyPersonstore->main_family_member == 1) {
                    $mainFamilyPersonId = $familyPersonstore->id;
                }
            }

            // 5d. Update family header
            $this->familyModel::where('id', $family->id)->update([
                'mainFamilyMemberFullName' => $mainMemberFullName,
                'familyPersonIds'          => json_encode($familyPersonIds),
                'mainFamilyPersonId'       => $mainFamilyPersonId,
                'updated_by'               => $this->userId,
            ]);

            DB::connection('dynamic_connection')->commit();
            DB::commit();

            return $this->successresponse(200, 'message', 'Family and family persons updated successfully', 'family', $this->familyPayload($family));

        } catch (\Throwable $e) {
            DB::connection('dynamic_connection')->rollBack();
            DB::rollBack();
            Log::error('familyUpdate failed: ' . $e->getMessage());
            return $this->successresponse(500, 'message', 'Something went wrong while updating family');
        }
    }

    /**
     * PUT updatefamilyperson/{family_person_id}
     * Update a single family person. Rules:
     *  - admin: can edit anyone, all fields
     *  - any member (incl. the head): can edit everyone in their own family
     *  - on a head's record these fields are admin-only: member_id,
     *    first_name, last_name, grandfather_name, surname, relationship_id,
     *    shakh_id, gender, dob, age
     *  - email: only the person themselves or an admin can change it
     *  - member_id / lifetime_member_no / receipt_number: admin only
     */
    public function updateFamilyPerson(Request $request, $family_person_id)
    {
        $person = $this->familyPersonModel::where('id', $family_person_id)
            ->where('is_deleted', 0)
            ->first();

        if (!$person) {
            return $this->successresponse(404, 'message', 'Family person not found');
        }

        $isAdmin = $this->isAppAdmin();

        // Review account: its email is managed by the seed command only.
        $targetIsReview = User::where('family_person_id', $person->id)
            ->where('is_review', 1)->exists();
        if ($targetIsReview && $request->has('email')
            && strtolower(trim((string) $request->email)) !== strtolower((string) $person->email)) {
            return $this->successresponse(403, 'message', "This is a shared test account for app review and its email can't be changed.");
        }

        // Requester's own family person (needed for member/head checks)
        $myFpId = User::where('id', $this->userId)->value('family_person_id');
        $myPerson = $myFpId ? $this->familyPersonModel::find($myFpId) : null;

        if (!$isAdmin) {
            if (!$myPerson || (int) $myPerson->family_id !== (int) $person->family_id) {
                return $this->successresponse(500, 'message', 'You are Unauthorized');
            }
        }

        $validator = Validator::make($request->all(), [
            'first_name'          => 'nullable|string|max:255',
            'last_name'           => 'nullable|string|max:255',
            'surname'             => 'nullable|string|max:255',
            'email'               => 'nullable|email',
            'relationship_id'     => 'nullable|integer',
            'dob'                 => 'nullable|date',
            'age'                 => 'nullable|integer|min:0|max:150',
            'address_pincode'     => 'nullable|integer',
            'company_pincode'     => 'nullable|integer',
            'shakh_id'            => 'nullable|integer',
            'work_type'           => 'nullable|in:job,business,homemaker,retired,student,farmer,none',
            'retired_title'       => 'nullable|string|max:255',
            'retired_description' => 'nullable|string',
            'study_level'         => 'nullable|in:school,college',
            'study_institute'     => 'nullable|string|max:255',
            'study_course'        => 'nullable|string|max:255',
            'study_year'          => 'nullable|string|max:255',
            'education'           => 'nullable|string|max:255',
            'blood_type'          => 'nullable|in:A+,A-,B+,B-,AB+,AB-,O+,O-',
            'grandfather_name'    => 'nullable|string|max:255',
            'willing_to_donate'   => 'nullable|in:0,1',
            'img'                 => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        if ($validator->fails()) {
            return $this->successresponse(422, 'message', $validator->errors()->first());
        }

        // Fields the head can never change on their own record
        $headLockedFields = [
            'member_id', 'first_name', 'last_name', 'surname',
            'relationship_id', 'grandfather_name',
        ];
        // dob / age / gender / shakh the head may fill ONCE when empty;
        // afterwards they are admin-only like the rest.
        $headFillOnceFields = ['shakh_id', 'shakh', 'gender', 'dob', 'age'];
        // On a head's record the locked fields are admin-only, no matter
        // which family member is doing the edit. Fill-once is allowed only
        // when the head edits their own record.
        $editingOwnHeadRecord = !$isAdmin && (int) $person->main_family_member === 1;
        $isOwnHeadRecord = $editingOwnHeadRecord && $myPerson
            && (int) $myPerson->id === (int) $person->id;

        $fields = [
            'first_name', 'last_name', 'surname', 'email', 'mobile',
            'address_house_no_building_name', 'address_landmark', 'address_area',
            'marital_status', 'gender', 'job_role', 'company_name',
            'company_house_no_building_name', 'company_landmark', 'company_area',
            'business_intro', 'services', 'seo_keywords', 'shakh',
            'work_type', 'retired_title', 'retired_description',
            'study_level', 'study_institute', 'study_course', 'study_year',
            'education', 'blood_type', 'grandfather_name', 'willing_to_donate',
            'dob', 'age', 'relationship_id',
            'address_country_id', 'address_state_id', 'address_city_id', 'address_pincode',
            'company_country_id', 'company_state_id', 'company_city_id', 'company_pincode',
            'business_category', 'business_subcategory', 'shakh_id',
        ];

        $personData = ['updated_by' => $this->userId];
        foreach ($fields as $field) {
            // willing_to_donate: absent = keep saved value; sent empty/null =
            // clear it. array_key_exists catches an explicit JSON null that
            // $request->has() would skip.
            $present = $field === 'willing_to_donate'
                ? array_key_exists($field, $request->all())
                : $request->has($field);
            if ($present) {
                if ($editingOwnHeadRecord) {
                    if (in_array($field, $headLockedFields, true)) {
                        continue;
                    }
                    // fill-once: allowed only on the head's own record while
                    // the stored value is still empty (dob 0000-00-00, age 0
                    // and empty strings count as empty)
                    if (in_array($field, $headFillOnceFields, true)
                        && !($isOwnHeadRecord && $this->isEmptyStoredValue($person->{$field} ?? null))) {
                        continue;
                    }
                }
                // email: admins, moderators and the family head may change it
                // (non-admins are already limited to their own family above).
                // Sending back the saved email is a no-op, not a refusal.
                if ($field === 'email') {
                    $sent = strtolower(trim((string) $request->email));
                    if ($sent !== strtolower((string) $person->email)) {
                        $isHead = $myPerson && (int) $myPerson->main_family_member === 1;
                        if (!$isAdmin && !$this->canModerate() && !$isHead) {
                            return $this->successresponse(403, 'message',
                                'Only an admin, moderator or the family head can change an email.');
                        }
                    }
                }
                $personData[$field] = $this->blankToNull($request->$field);
            }
        }
        $personData = $this->resolveShakhFields($request->all(), $personData);

        // shakh pair stays untouched on a head record unless the head fills
        // it for the first time while it is still empty
        if ($editingOwnHeadRecord
            && !($isOwnHeadRecord && $this->isEmptyStoredValue($person->shakh_id ?? null))) {
            unset($personData['shakh_id'], $personData['shakh']);
        }

        // grandfather_name is men-only
        $finalGender = $personData['gender'] ?? $person->gender ?? null;
        if (mb_strtolower((string) $finalGender) !== 'male' && array_key_exists('grandfather_name', $personData)) {
            $personData['grandfather_name'] = null;
        }

        if ($request->hasAny(['first_name', 'last_name', 'surname', 'grandfather_name', 'gender']) && !$editingOwnHeadRecord) {
            $personData['full_name'] = $this->buildFullName(
                $personData['first_name'] ?? $person->first_name ?? '',
                $personData['last_name'] ?? $person->last_name ?? '',
                $personData['grandfather_name'] ?? $person->grandfather_name ?? '',
                $personData['surname'] ?? $person->surname ?? '',
                $personData['gender'] ?? $person->gender ?? null
            );
        }

        // Admin-only fields
        if ($isAdmin) {
            $manualMemberId = trim((string) ($request->member_id ?? ''));
            if ($manualMemberId !== '') {
                if (strlen($manualMemberId) > 30) {
                    return $this->successresponse(422, 'message', 'member_id must be 30 characters or less.');
                }
                if ($this->familyPersonModel::where('member_id', $manualMemberId)
                        ->where('id', '!=', $person->id)->exists()) {
                    return $this->successresponse(422, 'message', "{$manualMemberId} is already used.");
                }
                $personData['member_id'] = $manualMemberId;
                $person->memberIdManual = true;
            }

            $memberRow = $this->memberModel::where('family_person_id', $person->id)->first();
            $memberUpdate = ['updated_by' => $this->userId];
            $excludeId = $memberRow->id ?? 0;
            if ($request->has('lifetime_member_no')) {
                $lifetimeNo = $this->blankToNull($request->lifetime_member_no);
                if ($lifetimeNo !== null &&
                    $this->memberModel::where('lifetime_member_no', $lifetimeNo)
                        ->where('is_deleted', 0)
                        ->where('id', '!=', $excludeId)->exists()) {
                    return $this->successresponse(422, 'message', 'Lifetime member number already exists');
                }
                $memberUpdate['lifetime_member_no'] = $lifetimeNo;
            }
            if ($request->has('receipt_number')) {
                $receiptNo = $this->blankToNull($request->receipt_number);
                if ($receiptNo !== null &&
                    $this->memberModel::where('receipt_number', $receiptNo)
                        ->where('is_deleted', 0)
                        ->where('id', '!=', $excludeId)->exists()) {
                    return $this->successresponse(422, 'message', 'Receipt number already exists');
                }
                $memberUpdate['receipt_number'] = $receiptNo;
            }
            if ($memberRow) {
                $memberRow->update($memberUpdate);
            } elseif (count($memberUpdate) > 1) {
                // head (or any person) without a members row yet - create it
                $memberUpdate['family_id']        = $person->family_id;
                $memberUpdate['family_person_id'] = $person->id;
                $memberUpdate['status']           =
                    !empty($memberUpdate['lifetime_member_no'])
                    && !empty($memberUpdate['receipt_number']) ? 1 : 0;
                $memberUpdate['is_deleted']       = 0;
                $memberUpdate['created_by']       = $this->userId;
                $this->memberModel::create($memberUpdate);
            }
        }

        $person->update($personData);

        // Keep linked user row in sync
        $user = User::where('family_person_id', $person->id)->first();
        if ($user) {
            $user->update([
                'firstname'  => $person->first_name,
                'lastname'   => $person->last_name,
                'email'      => $person->email,
                'contact_no' => $person->mobile,
                'country_id' => $person->address_country_id,
                'state_id'   => $person->address_state_id,
                'city_id'    => $person->address_city_id,
                'pincode'    => $person->address_pincode,
                'updated_by' => $this->userId,
            ]);
        }

        // Keep family header name in sync when head name changes
        $this->familyModel::where('id', $person->family_id)
            ->where('mainFamilyPersonId', $person->id)
            ->update([
                'mainFamilyMemberFullName' => $person->full_name,
                'updated_by'               => $this->userId,
            ]);

        $this->storeFamilyPersonImage($request->file('img'), $user);

        $person = $this->familyPersonModel::with('shakhMaster')->find($person->id);
        $this->attachUserImage($person, $user->img ?? null);

        return $this->successresponse(200, 'data', $person);
    }

    /**
     * Get the profile photo of a family person.
     * family_person.id -> users.family_person_id -> users.img
     * Returns the image file directly; JSON errors when missing.
     */
    public function familyPersonPhoto($id)
    {
        if ($this->rp['societymodule']['familymembers']['view'] != 1) {
            return $this->successresponse(500, 'message', 'You are Unauthorized');
        }

        $familyPerson = $this->familyPersonModel::where('id', $id)
            ->where('is_deleted', 0)
            ->first();

        if (!$familyPerson) {
            return $this->successresponse(404, 'message', 'Family person not found');
        }

        if ($this->reviewPersonContentBlocked($familyPerson->id)
            || in_array((int) $familyPerson->id, $this->hiddenPendingPersonIds(), true)) {
            return $this->successresponse(404, 'message', 'Family person not found');
        }

        $user = User::where('family_person_id', $familyPerson->id)
            ->where('is_deleted', 0)
            ->first();

        if (!$user) {
            return $this->successresponse(404, 'message', 'User not found for this family person');
        }

        if (empty($user->img)) {
            return $this->successresponse(404, 'message', 'No image found for this family person');
        }

        $imagePath = public_path('uploads/' . $user->img);

        if (!is_file($imagePath)) {
            return $this->successresponse(404, 'message', 'Image file not found');
        }

        return response()->file($imagePath);
    }

    // family destroy with all family persons
    public function familyDestroy($id)
    {
        if ($this->rp['societymodule']['familymembers']['delete'] != 1) {
            return $this->successresponse(500, 'message', 'You are Unauthorized');
        }

        $family = $this->familyModel::where('id', $id)->first();

        if (!$family) {
            return $this->successresponse(404, 'message', 'Family not found');
        }

        $familyPersons = $this->familyPersonModel
            ::where('family_id', $id)
            ->where('is_deleted', 0)
            ->get();

        $members = $this->memberModel
            ::where('family_id', $id)
            ->get();

        // Soft delete family
        $family->is_deleted = 1;
        $family->updated_by = $this->userId;
        $family->save();

        // Soft delete members
        foreach ($members as $m) {
            $m->is_deleted = 1;
            $m->updated_by = $this->userId;
            $m->save();
        }

        // Soft delete family persons + users
        foreach ($familyPersons as $familyPerson) {
            $familyPerson->is_deleted = 1;
            $familyPerson->updated_by = $this->userId;
            $familyPerson->save();

            User::where('family_person_id', $familyPerson->id)->update([
                'is_deleted' => 1,
                'updated_by' => $this->userId,
            ]);
        }

        return $this->successresponse(200, 'message', 'Family deleted successfully');
    }

    /**
     * Delete own account - user passes only their own user_id (token params).
     * No permission check: a user can always remove their own account.
     * Soft-deletes everywhere: users, family_person, members, kraobari_member,
     * and removes the person id from families.familyPersonIds.
     */
    public function deleteaccount(Request $request)
    {
        $user = User::where('id', $this->userId)->where('is_deleted', 0)->first();

        if (!$user) {
            return $this->successresponse(404, 'message', 'User not found');
        }

        if ($user->is_review) {
            return $this->successresponse(403, 'message', "This is a shared test account for app review and can't be deleted.");
        }

        $familyPersonId = $user->family_person_id;

        DB::connection('dynamic_connection')->beginTransaction();
        DB::beginTransaction();

        try {
            // 1. master users table - deactivate account + clear tokens
            $user->update([
                'is_deleted'      => 1,
                'is_active'       => 0,
                'user_login'      => 0,
                'api_token'       => null,
                'super_api_token' => null,
            ]);

            if ($familyPersonId) {
                $familyPerson = $this->familyPersonModel::where('id', $familyPersonId)->first();

                if ($familyPerson) {
                    // 2. family_person - soft delete
                    $familyPerson->update([
                        'is_deleted' => 1,
                        'updated_by' => $this->userId,
                    ]);

                    // 3. families - remove this id from familyPersonIds + clear mainFamilyPersonId
                    $family = $this->familyModel::where('id', $familyPerson->family_id)->first();
                    if ($family) {
                        $ids = json_decode($family->familyPersonIds, true) ?: [];
                        $ids = array_values(array_filter($ids, fn($pid) => (string) $pid !== (string) $familyPersonId));

                        $familyUpdate = [
                            'familyPersonIds' => json_encode($ids),
                            'updated_by'      => $this->userId,
                        ];
                        if ((string) $family->mainFamilyPersonId === (string) $familyPersonId) {
                            $familyUpdate['mainFamilyPersonId'] = null;
                        }
                        $family->update($familyUpdate);
                    }

                    // 4. members - soft delete
                    $this->memberModel::where('family_person_id', $familyPersonId)
                        ->where('is_deleted', 0)
                        ->update(['is_deleted' => 1, 'updated_by' => $this->userId]);

                    // 5. kraobari_member - soft delete
                    $this->karobarimemberModel::where('familyPersonId', $familyPersonId)
                        ->where('is_deleted', 0)
                        ->update(['is_deleted' => 1, 'updated_by' => $this->userId]);
                }
            }

            DB::connection('dynamic_connection')->commit();
            DB::commit();

            return $this->successresponse(200, 'message', 'Account deleted successfully');

        } catch (\Throwable $e) {
            DB::connection('dynamic_connection')->rollBack();
            DB::rollBack();
            Log::error('deleteaccount failed: ' . $e->getMessage());
            return $this->successresponse(500, 'message', 'Something went wrong while deleting account');
        }
    }

    /**
     * Permission check for member id settings (societymodule.memberidsettings).
     */
    private function hasMemberIdSettingsPermission($action)
    {
        return ($this->rp['societymodule']['memberidsettings'][$action] ?? 0) == 1;
    }

    /**
     * Read the member id settings row (single row per company DB).
     */
    private function memberIdSettingsRow()
    {
        $settings = DB::connection('dynamic_connection')->table('member_id_settings')->first();

        if (!$settings) {
            DB::connection('dynamic_connection')->table('member_id_settings')->insertOrIgnore([
                'id'               => 1,
                'member_id_prefix' => 'SNM_',
                'member_id_next'   => 1,
                'member_id_digits' => 2,
                'enabled'          => 1,
            ]);
            $settings = DB::connection('dynamic_connection')->table('member_id_settings')->first();
        }

        return $settings;
    }

    private function memberIdSettingsPayload($settings)
    {
        return [
            'prefix'      => $settings->member_id_prefix,
            'next_number' => (int) $settings->member_id_next,
            'digits'      => (int) $settings->member_id_digits,
            'enabled'     => (bool) ($settings->enabled ?? true),
            'next_id'     => $settings->member_id_prefix . str_pad($settings->member_id_next, $settings->member_id_digits, '0', STR_PAD_LEFT),
        ];
    }

    /**
     * GET /api/memberidsettings - admin only.
     */
    public function memberIdSettings(Request $request)
    {
        if (!$this->hasMemberIdSettingsPermission('show')) {
            return response()->json(['status' => 403, 'message' => 'You are Unauthorized'], 403);
        }

        return $this->successresponse(200, 'data', $this->memberIdSettingsPayload($this->memberIdSettingsRow()));
    }

    /**
     * PUT /api/memberidsettings - admin only.
     * Body: prefix, next_number, digits
     */
    public function updateMemberIdSettings(Request $request)
    {
        if (!$this->hasMemberIdSettingsPermission('edit')) {
            return response()->json(['status' => 403, 'message' => 'You are Unauthorized'], 403);
        }

        $validated = Validator::make($request->all(), [
            'prefix'      => 'required|string|min:1|max:10|regex:/^[A-Za-z0-9_-]+$/',
            'next_number' => 'required|integer|min:1',
            'digits'      => 'required|integer|min:1|max:6',
            'enabled'     => 'sometimes|boolean',
        ]);

        if ($validated->fails()) {
            return $this->successresponse(422, 'message', $validated->errors()->first());
        }

        $settings = $this->memberIdSettingsRow();
        $nextId = $request->prefix . str_pad($request->next_number, $request->digits, '0', STR_PAD_LEFT);

        // Reject if the resulting next_id already exists on a family person
        if ($this->familyPersonModel::where('member_id', $nextId)->exists()) {
            return $this->successresponse(422, 'message', "{$nextId} is already used. Pick a higher number.");
        }

        $update = [
            'member_id_prefix' => $request->prefix,
            'member_id_next'   => $request->next_number,
            'member_id_digits' => $request->digits,
        ];
        if ($request->has('enabled')) {
            $update['enabled'] = $request->boolean('enabled');
        }

        DB::connection('dynamic_connection')->table('member_id_settings')
            ->where('id', $settings->id)
            ->update($update);

        return $this->successresponse(200, 'data', $this->memberIdSettingsPayload($this->memberIdSettingsRow()));
    }
}


