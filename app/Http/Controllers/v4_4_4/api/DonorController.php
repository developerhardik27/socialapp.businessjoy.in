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

class DonorController extends commonController
{
    public $userId, $companyId, $masterdbname, $rp, $familyrelationModel, $familyModel, $familyPersonModel, $businesscategoryModel, $businesssubcategoryModel, $data_formateModel,$user_permissionModel,$donorModel;
    public function __construct(Request $request)
    {

        $this->companyId = $request->company_id;
        $this->userId = $request->user_id;

        $this->dbname($this->companyId);
        // master company (company_id=1) resolves dynamic_connection to the
        // master DB which has no tenant tables - answer cleanly, not 1146
        $this->requireTenantTable('donor', 'Donation');
        $user_rp = DB::connection('dynamic_connection')->table('user_permissions')->where('user_id', $this->userId)->value('rp');

        // members without a permission row get a zeroed donation module:
        // they can list/add donations, admin-only actions stay blocked
        $this->rp = json_decode($user_rp ?: '{}', true) ?: [];
        $this->rp['societymodule']['donation'] = $this->rp['societymodule']['donation']
            ?? ['show' => 0, 'add' => 0, 'view' => 0, 'edit' => 0, 'delete' => 0, 'alldata' => 0];

        $this->masterdbname = DB::connection()->getDatabaseName();
        $this->familyrelationModel = $this->getmodel('FamilyRelation');
        $this->familyModel = $this->getmodel('Family');
        $this->familyPersonModel= $this->getmodel('FamilyPerson');
        $this->memberModel = $this->getmodel('Member');
        $this->businesscategoryModel = $this->getmodel('BusinessCategory');
        $this->businesssubcategoryModel = $this->getmodel('BusinessSubCategory');
        $this->user_permissionModel = $this->getmodel('user_permission');
        $this->donorModel = $this->getmodel('Donor');
        $this->donestiontypeModel = $this->getmodel('Donestiontype');
       
    }
    /**
     * Admin = can see all donation data (alldata permission).
     */
    private function isAdmin()
    {
        return ($this->rp['societymodule']['donation']['alldata'] ?? 0) == 1;
    }

    private function forbidden()
    {
        return response()->json(['status' => 403, 'message' => 'You are Unauthorized'], 403);
    }

    /**
     * Adder display name from the master users table (cross-database).
     */
    private function creatorNames(array $userIds)
    {
        return User::whereIn('id', array_filter($userIds))
            ->get()
            ->mapWithKeys(fn($u) => [$u->id => trim($u->firstname . ' ' . $u->lastname)]);
    }

    public function index(Request $request)
    {
        // All logged-in members can list donations.
        // Members: approved rows + their own pending/rejected (limited fields).
        // Admins (alldata): everything with all fields.

        $isAdmin = $this->isAdmin();

        $donors = $this->donorModel::leftjoin('donestion_type', 'donor.donation_type_id', '=', 'donestion_type.id')->leftjoin('family_person', 'donor.familyPersonId', '=', 'family_person.id')->where('donor.is_deleted', 0);

        if ($isAdmin) {
            // Admins see everything; ?status= filter is admin-only
            if ($request->filled('status')) {
                $donors = $donors->where('donor.status', $request->status);
            }
        } else {
            // Members: all approved rows + their own pending/rejected rows
            $donors = $donors->where(function ($q) {
                $q->where('donor.status', 'approved')
                    ->orWhere('donor.created_by', $this->userId);
            });
        }

        // review-account sample data stays invisible to real members;
        // the review account sees only its own
        $reviewPersonIds = $this->reviewFamilyPersonIds();
        if ($this->isReviewAccountUser()) {
            $donors = $donors->whereIn('donor.familyPersonId', $reviewPersonIds);
        } elseif (!empty($reviewPersonIds) && !$this->isModeratorOrAdmin()) {
            $donors = $donors->whereNotIn('donor.familyPersonId', $reviewPersonIds);
        }

        if ($request->filled('category')) {
            $donors = $donors->where('donor.category', $request->category);
        }

        if ($isAdmin) {
            $donors = $donors->select('donor.*', 'donestion_type.name as donation_type_name', 'family_person.full_name as family_person_name');
        } else {
            // Members get limited fields only - no mobile or email
            $donors = $donors->select('donor.id', 'donor.first_name', 'donor.last_name', 'donor.surname', 'donestion_type.name as donation_type_name', 'donor.donate_date', 'donor.amount', 'donor.category', 'donor.status', 'donor.created_by');
        }

        $donors = $donors->get();

        if ($isAdmin && $donors->isNotEmpty()) {
            $names = $this->creatorNames($donors->pluck('created_by')->all());
            $donors->each(fn($d) => $d->created_by_name = $names[$d->created_by] ?? null);
        }

         if ($donors->isEmpty()) {
            return DataTables::of($donors)
                ->with([
                    'status' => 404,
                    'message' => 'No Data Found',
                ])
                ->make(true);
        }
        return DataTables::of($donors)
            ->with([
                'status' => 200,
            ])
            ->make(true);

    }
    public function store(Request $request)
    {
        // All logged-in members can add a donation.
        // Admin adds -> approved; member adds -> pending.
        // dd($request->all());
        $validated = Validator::make($request->all(), [
            'amount' => 'required|numeric',
            'first_name' => 'required|string',
            'last_name' => 'required|string',
            'email' => 'required|email',
            'mobile' => 'required',
            'donate_date' => 'required|date',
            'donation_type_id' => 'required|integer',
        ]);
        
        if ($validated->fails()) {
            return $this->successresponse(422, 'message', $validated->errors()->first());
        }
        
        $category = in_array($request->category, ['regular', 'jamanvar']) ? $request->category : 'regular';
        $status = $this->isAdmin() ? 'approved' : 'pending';

        $donor = $this->donorModel::create([
            'amount' => $request->amount,
            'familyPersonId' => $request->familyPersonId,
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'surname' => $request->surname,
            'email' => $request->email,
            'mobile' => $request->mobile,
            'donate_date' => $request->donate_date,
            'donation_type_id' => $request->donation_type_id,
            'category' => $category,
            'status' => $status,
            'created_by' => $this->userId,
        ]);
        if(!$donor){
            return $this->successresponse(500, 'message', 'Donor not created');
        }
        return $this->successresponse(200, 'message', 'Donor created successfully', 'data', ['status' => $status]);
    }
    
    public function show($id)
    {
        // if ($this->rp['societymodule']['donation']['view'] != 1) {
        //     return $this->successresponse(500, 'message', 'You are Unauthorized');
        // }
        
        $donor = $this->donorModel::leftjoin('donestion_type', 'donor.donation_type_id', '=', 'donestion_type.id')->leftjoin('family_person', 'donor.familyPersonId', '=', 'family_person.id')->select('donor.*', 'donestion_type.name as donation_type_name', 'family_person.full_name as family_person_name')->find($id);
        
        if(!$donor){
            return $this->errorresponse(404, 'message', 'No such donor found!');
        }
        
        return $this->successresponse(200, 'data', $donor);
    }
    
    public function edit($id)
    {
        // if ($this->rp['societymodule']['donation']['edit'] != 1 || !$this->isAdmin()) {
        //     return $this->forbidden();
        // }

        $donor = $this->donorModel::leftjoin('donestion_type', 'donor.donation_type_id', '=', 'donestion_type.id')->leftjoin('family_person', 'donor.familyPersonId', '=', 'family_person.id')->where('donor.id', $id)->select('donor.*', 'donestion_type.name as donation_type_name', 'family_person.full_name as family_person_name')->first();

        if(!$donor){
            return $this->errorresponse(404, 'message', 'No such donor found!');
        }

        // donor.* already carries category/status/created_by; add the adder's name
        $donor->created_by_name = $this->creatorNames([$donor->created_by])[$donor->created_by] ?? null;

        return $this->successresponse(200, 'data', $donor);
    }
    
    public function update(Request $request, $id)
    {
        if ($this->rp['societymodule']['donation']['edit'] != 1 || !$this->isAdmin()) {
            return $this->forbidden();
        }

        $validated = Validator::make($request->all(), [
            'amount' => 'required|numeric',
            'first_name' => 'required|string',
            'last_name' => 'required|string',
            'email' => 'required|email',
            'mobile' => 'required',
            'donate_date' => 'required|date',
            'donation_type_id' => 'required|integer',
            'category' => 'nullable|in:regular,jamanvar',
        ]);

        if ($validated->fails()) {
            return $this->successresponse(422, 'message', $validated->errors()->first());
        }

        $donor = $this->donorModel::find($id);

        if(!$donor){
            return $this->errorresponse(404, 'message', 'No such donor found!');
        }

        $updateData = [
            'amount' => $request->amount,
            'familyPersonId' => $request->familyPersonId,
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'surname' => $request->surname,
            'email' => $request->email,
            'mobile' => $request->mobile,
            'donate_date' => $request->donate_date,
            'donation_type_id' => $request->donation_type_id,
            'updated_by' => $this->userId,
        ];

        // admin can move a donation between the two lists
        if ($request->filled('category')) {
            $updateData['category'] = $request->category;
        }

        $donor->update($updateData);
        
        if(!$donor){
            return $this->errorresponse(500, 'message', 'Donor not updated!');
        }
        
        return $this->successresponse(200, 'message', 'Donor updated successfully.');
    }
    
    public function destory($id)
    {
        if ($this->rp['societymodule']['donation']['delete'] != 1 || !$this->isAdmin()) {
            return $this->forbidden();
        }

        $donor = $this->donorModel::find($id);

        if(!$donor){
            return $this->errorresponse(404, 'message', 'No such donor found!');
        }

        $donor->update([
            'is_deleted' => 1,
            'updated_by' => $this->userId,
        ]);

        return $this->successresponse(200, 'message', 'Donor deleted successfully.');
    }

    /**
     * Approve or reject a donation - admin only.
     * PUT /api/donor/status/{id}  body: status = approved|rejected
     */
    public function updateStatus(Request $request, $id)
    {
        if (!$this->isAdmin()) {
            return $this->forbidden();
        }

        $validated = Validator::make($request->all(), [
            'status' => 'required|in:approved,rejected',
        ]);

        if ($validated->fails()) {
            return $this->successresponse(422, 'message', $validated->errors()->first());
        }

        $donor = $this->donorModel::find($id);

        if (!$donor) {
            return $this->errorresponse(404, 'message', 'No such donor found!');
        }

        $donor->update([
            'status' => $request->status,
            'approved_by' => $this->userId,
            'updated_by' => $this->userId,
        ]);

        return $this->successresponse(200, 'message', 'Donation ' . $request->status . ' successfully.', 'data', ['status' => $request->status]);
    }
    public function donationTypes(Request $request)
    {
        $donationTypes = $this->donestiontypeModel::where('is_deleted', 0)->get();
        return $this->successresponse(200, 'data', $donationTypes);
    }
    public function persons(Request $request)
    {
        // Review (Play Store test) accounts: real members must not see the
        // sample family; the review account sees only the sample family.
        $reviewPersonIds = $this->reviewFamilyPersonIds();
        $personsQuery = $this->familyPersonModel::with('shakhMaster')->where('is_deleted', 0);
        if ($this->isReviewAccountUser()) {
            $personsQuery->whereIn('id', $reviewPersonIds);
        } elseif (!empty($reviewPersonIds) && !$this->isModeratorOrAdmin()) {
            $personsQuery->whereNotIn('id', $reviewPersonIds);
        }
        // heads who still owe first-login setup are invisible to members
        $pending = $this->hiddenPendingPersonIds();
        if (!empty($pending)) {
            $personsQuery->whereNotIn('id', $pending);
        }
        $persons = $personsQuery->get();

        $userImages = User::whereIn('family_person_id', $persons->pluck('id'))
            ->where('is_deleted', 0)
            ->pluck('img', 'family_person_id');

        $memberRows = $this->memberModel::whereIn('family_person_id', $persons->pluck('id'))
            ->where('is_deleted', 0)
            ->get(['family_person_id', 'receipt_number', 'lifetime_member_no'])
            ->keyBy('family_person_id');

        $persons->each(function ($person) use ($userImages, $memberRows) {
            $img = $userImages[$person->id] ?? null;
            $person->img = $img;
            $person->image_url = $img ? url('uploads/' . $img) : null;
            $person->receipt_number = $memberRows[$person->id]->receipt_number ?? null;
            $person->lifetime_member_no = $memberRows[$person->id]->lifetime_member_no ?? null;
        });

        return $this->successresponse(200, 'data', $persons);
    }
}
