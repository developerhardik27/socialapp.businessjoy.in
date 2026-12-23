<?php

namespace App\Http\Controllers\v4_4_4\api;
use App\Models\v4_4_4\Family;
use App\Models\v4_4_4\FamilyPerson;
use App\Models\v4_4_4\Member;
use App\Models\v4_4_4\Event;
use App\Models\v4_4_4\EventComment;
use App\Models\v4_4_4\EventLike;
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

class typeorstatusController extends commonController
{
    public $userId, $companyId, $masterdbname, $rp, $familyrelationModel, $familyModel, $familyPersonModel, $businesscategoryModel, $businesssubcategoryModel, $data_formateModel,$user_permissionModel,$donorModel,$eventModel,$eventCommentModel,$eventLikeModel,$applicationModel,$policieModel,$karobarimeetingModel,$typeModel,$statusModel;
    public function __construct(Request $request)
    {

        $this->companyId = $request->company_id;
        $this->userId = $request->user_id;

        $this->dbname($this->companyId);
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
        $this->donorModel = $this->getmodel('Donor');
        $this->donestiontypeModel = $this->getmodel('Donestiontype');
        $this->eventModel = $this->getmodel('Event');
        $this->eventCommentModel = $this->getmodel('EventComment');
        $this->eventLikeModel = $this->getmodel('EventLike');
        $this->applicationModel = $this->getmodel('Application');
        $this->policieModel = $this->getmodel('Policie');
        $this->karobarimeetingModel = $this->getmodel('Karobarimeeting');
        $this->karobari_meetings_attendanceModel = $this->getmodel('Karobari_meetings_attendance');
        $this->karobarimemberModel = $this->getmodel('karobarimember');
        $this->familyPersonModel = $this->getmodel('FamilyPerson');
        $this->typeModel = $this->getmodel('type');
        $this->statusModel = $this->getmodel('status');
    }

    public function typeindex(Request $request)
    {
        $types = $this->typeModel::where('category', $request->page)->where('is_deleted', 0)->get();
        if(!$types)
            {
                return $this->successresponse(404, 'message', 'Type not found');
            }
        return $this->successresponse(200,'types',$types);
    }

    /**
     * POST /applicationtype/add - admin only.
     * Creates an application type with optional max_amount (empty = no limit).
     */
    public function applicationTypeStore(Request $request)
    {
        if (!$this->isAppAdmin()) {
            return $this->successresponse(500, 'message', 'You are Unauthorized');
        }
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'max_amount' => 'nullable|numeric|min:0',
        ]);
        if ($validator->fails()) {
            return $this->successresponse(422, 'message', $validator->errors()->first());
        }
        $type = $this->typeModel::create([
            'name' => trim($request->name),
            'category' => 'application',
            'max_amount' => $request->max_amount === '' || $request->max_amount === null
                ? null : $request->max_amount,
            'created_by' => $this->userId,
        ]);
        return $this->successresponse(200, 'type', $type);
    }

    /**
     * PUT /applicationtype/update/{id} - admin only.
     */
    public function applicationTypeUpdate(Request $request, $id)
    {
        if (!$this->isAppAdmin()) {
            return $this->successresponse(500, 'message', 'You are Unauthorized');
        }
        $type = $this->typeModel::where('id', $id)
            ->where('category', 'application')
            ->where('is_deleted', 0)
            ->first();
        if (!$type) {
            return $this->successresponse(404, 'message', 'Type not found');
        }
        $validator = Validator::make($request->all(), [
            'name' => 'nullable|string|max:255',
            'max_amount' => 'nullable|numeric|min:0',
        ]);
        if ($validator->fails()) {
            return $this->successresponse(422, 'message', $validator->errors()->first());
        }
        $data = ['updated_by' => $this->userId];
        if ($request->has('name')) {
            $data['name'] = trim($request->name);
        }
        if ($request->has('max_amount')) {
            $data['max_amount'] = $request->max_amount === '' || $request->max_amount === null
                ? null : $request->max_amount;
        }
        $type->update($data);
        return $this->successresponse(200, 'type', $type->fresh());
    }

    /**
     * PUT /applicationtype/delete/{id} - admin only (soft delete).
     */
    public function applicationTypeDestroy(Request $request, $id)
    {
        if (!$this->isAppAdmin()) {
            return $this->successresponse(500, 'message', 'You are Unauthorized');
        }
        $type = $this->typeModel::where('id', $id)
            ->where('category', 'application')
            ->where('is_deleted', 0)
            ->first();
        if (!$type) {
            return $this->successresponse(404, 'message', 'Type not found');
        }
        $type->update(['is_deleted' => 1, 'updated_by' => $this->userId]);
        return $this->successresponse(200, 'message', 'Type deleted successfully');
    }

    public function statusindex(Request $request)
    {
        $status = $this->statusModel::where('category', $request->page)->get();
        if(!$status)
            {
                return $this->successresponse(404, 'message', 'Status not found');
            }
        return $this->successresponse(200,'status',$status);
    }
}
