<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

use \Mpdf\Mpdf;

use DateTime;

class Inmates extends BaseController
{
    public function index($uri_status = null){

        $db = \Config\Database::connect();

        // 1. Auto-migration: ensure ENUM includes 'rejected' and 'cancelled' on server
        try {
            $colRes = $db->query("SHOW COLUMNS FROM saiyoojyam_inmates LIKE 'inmates_status'")->getRow();
            if ($colRes && stripos($colRes->Type, "'rejected'") === false) {
                $db->query("ALTER TABLE saiyoojyam_inmates MODIFY COLUMN inmates_status ENUM('pending','active','checked_out','rejected','cancelled') NOT NULL DEFAULT 'pending'");
            }
            $db->query("ALTER TABLE saiyoojyam_inmates MODIFY COLUMN inmates_place_of_work varchar(255) NOT NULL DEFAULT ''");
        } catch (\Throwable $e) {}

        // 2. Auto-heal: convert any empty string or corrupted status records to 'rejected'
        try {
            $db->table('saiyoojyam_inmates')
                ->where('inmates_status', '')
                ->orWhere('inmates_status IS NULL', null, false)
                ->update(['inmates_status' => 'rejected']);
        } catch (\Throwable $e) {}

        $this->common_model->AutoCheckoutInmates();

        $ref = $this->request->getGet('ref');

        $check_in = $this->request->getGet('check_in');

        $check_out = $this->request->getGet('check_out');

        $conditions = array();

        $payMap = array('paid' => 1, 'unpaid' => 0, 'partial' => 2, 'advance' => 3);

        $status = $this->request->getGet('status');

        $pay = $this->request->getGet('pay');

        if(empty($status) && empty($pay) && !empty($uri_status)){

            if(preg_match('/^(active|checked_out)_(paid|unpaid|partial|advance)$/', $uri_status, $m)){

                $status = $m[1];

                $pay = $m[2];

            }
            elseif(array_key_exists($uri_status, $payMap)){

                $pay = $uri_status;

            }
            else{

                $status = $uri_status;

            }

        }

        if(!empty($pay) && !empty($status)){

            $data['pagedata'] = $this->common_model->InmatesByPaymentStatus($payMap[$pay], $status);

        }
        elseif(!empty($pay)){

            $data['pagedata'] = $this->common_model->InmatesByPaymentStatus($payMap[$pay]);

        }
        else{

            if(!empty($status) && in_array($status, array('active','checked_out'), true)){

                $conditions['inmates_status'] = $status;

            } elseif(empty($status)){

                // Only include legitimate active or checked-out inmates in official Inmates list
                $conditions['inmates_status IN'] = array('active', 'checked_out');

            }

            if(!empty($ref)){

                $conditions['inmates_uid'] = $ref;

            }

            if(!empty($check_in)){

                $conditions['inmates_check_in_date'] = $check_in;

            }

            if(!empty($check_out)){

                $conditions['inmates_check_out_date'] = $check_out;

            }

            $data['pagedata'] = $this->common_model->FetchInmatesActiveFirst($conditions);

        }

        $data['rooms_data'] = $this->common_model->FetchAll('saiyoojyam_rooms');

        $data['buildings'] = $this->common_model->FetchAll('saiyoojyam_building');

        $data['room_types'] = $this->common_model->FetchAll('saiyoojyam_room_type');

        $db = \Config\Database::connect();
        $data['reffers'] = $db->table('saiyoojyam_inmates')
            ->whereNotIn('inmates_status', array('pending', 'rejected', 'cancelled'))
            ->orderBy('inmates_uid', 'ASC')
            ->get()
            ->getResult();

        $data['active_ref'] = $ref;

        $data['active_check_in'] = $check_in;

        $data['active_check_out'] = $check_out;

        $data['active_status'] = $status;

        $data['active_pay'] = $pay;

        
        return view('admin/view_inmates',$data);
    }


    public function View($id = null){

        if(empty($id)){
            return redirect()->to(site_url().'Admin/Inmates');
        }

        $joins = array(
            array(
                'table' => 'saiyoojyam_building',
                'pk'    => 'building_id',
                'fk'    => 'inmates_building',
            ),
            array(
                'table' => 'saiyoojyam_room_type',
                'pk'    => 'room_type_id',
                'fk'    => 'inmates_room_type',
            ),
            array(
                'table' => 'saiyoojyam_rooms',
                'pk'    => 'rooms_id',
                'fk'    => 'inmates_rooms',
            ),
        );

        $data['inmate'] = $this->common_model->SingleRowJoin('saiyoojyam_inmates',array('inmates_id' => $id),$joins);

        if(empty($data['inmate'])){

            $flashdata = array(
                'type' => 'error',
                'msg'  => 'Inmate not found',
            );

            $this->session->setFlashdata('alert',$flashdata);

            return redirect()->to(site_url().'Admin/Inmates');
        }

        $data['duration'] = $this->common_model->SingleRow('saiyoojyam_duration_of_stay',array('duration_id' => $data['inmate']->inmates_duration_of_stay));

        return view('admin/view_inmate',$data);
    }

    


    public function Add()
    {
    
        if ($this->request->getMethod() === 'POST') {

            // Get the uploaded files
            $idProof = $this->request->getFile('inmates_id_proof');
            $photo = $this->request->getFile('inmates_photo');

            $idProofName = null;
            $photoName = null;

            // Upload directory
            $uploadPath = WRITEPATH . 'uploads/inmates/';

            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0777, true);
            }

            // Handle ID Proof upload
            if ($idProof && $idProof->isValid() && !$idProof->hasMoved()) {
                $idProofName = $idProof->getRandomName();
                $idProof->move($uploadPath, $idProofName);
            } 

            // Handle Photo upload
            if ($photo && $photo->isValid() && !$photo->hasMoved()) {
                $photoName = $photo->getRandomName();
                $photo->move($uploadPath, $photoName);
            } 
            
            // Collect other form inputs
            $check_in_date = $this->request->getPost('inmates_check_in_date');
            
            if(!empty($this->request->getPost('inmates_check_out_date'))){
                 
                $check_out_date = $this->request->getPost('inmates_check_out_date');
            }else{

                $check_out_date = "0000-00-00";
            }

            if($check_out_date != '0000-00-00' && strtotime($check_out_date) <= strtotime($check_in_date)){

                $response['status'] = false;

                $response['msg'] = 'Check out date must be after the check in date';

                echo json_encode($response);

                return;
            }
            
            
            $email = trim((string)$this->request->getPost('inmates_email'));
            if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $response['status'] = false;
                $response['msg'] = 'Please enter a valid email address.';
                echo json_encode($response);
                return;
            }

            // Check if email belongs to another active or pending resident (in Add mode)
            $db = \Config\Database::connect();
            if (!empty($email)) {
                $conflictInmate = $db->table('saiyoojyam_inmates')
                    ->where('LOWER(inmates_email)', strtolower($email))
                    ->whereIn('inmates_status', ['active', 'pending'])
                    ->get()
                    ->getRow();

                if ($conflictInmate) {
                    $response['status'] = false;
                    $response['msg'] = "The email '{$email}' is already registered to another resident ({$conflictInmate->inmates_name} - {$conflictInmate->inmates_uid}).";
                    echo json_encode($response);
                    return;
                }
            }

            // Check if phone number belongs to another active or pending resident (in Add mode)
            $phone = trim((string)$this->request->getPost('inmates_phone_no'));
            if (!empty($phone)) {
                $cleanPhoneDigits = preg_replace('/\D/', '', $phone);
                $normPhone10 = (strlen($cleanPhoneDigits) >= 10) ? substr($cleanPhoneDigits, -10) : $cleanPhoneDigits;

                $phoneConflictQuery = $db->table('saiyoojyam_inmates')
                    ->whereIn('inmates_status', ['active', 'pending'])
                    ->groupStart()
                        ->where('inmates_phone_no', $phone)
                        ->orWhere('inmates_phone_no', $normPhone10)
                        ->orWhere('inmates_phone_no', '+91' . $normPhone10)
                        ->orWhere('inmates_phone_no', '0' . $normPhone10)
                    ->groupEnd();

                $conflictPhone = $phoneConflictQuery->get()->getRow();
                if ($conflictPhone) {
                    $response['status'] = false;
                    $response['msg'] = "The phone number '{$phone}' is already registered to another resident ({$conflictPhone->inmates_name} - {$conflictPhone->inmates_uid}).";
                    echo json_encode($response);
                    return;
                }
            }

            $roomId = $this->request->getPost('inmates_rooms');
            $buildingId = $this->request->getPost('inmates_building');
            $roomTypeId = $this->request->getPost('inmates_room_type');

            // Check if resident with exact same name is already in this room
            $name = trim((string)$this->request->getPost('inmates_name'));
            if (!empty($name) && !empty($roomId)) {
                $conflictNameRoom = $db->table('saiyoojyam_inmates')
                    ->where('LOWER(TRIM(inmates_name))', strtolower($name))
                    ->where('inmates_rooms', $roomId)
                    ->whereIn('inmates_status', ['active', 'pending'])
                    ->get()
                    ->getRow();

                if ($conflictNameRoom) {
                    $response['status'] = false;
                    $response['msg'] = "A resident named '{$name}' is already assigned to this room ({$conflictNameRoom->inmates_uid}).";
                    echo json_encode($response);
                    return;
                }
            }

            $db = \Config\Database::connect();
            $tariff = null;
            if (!empty($buildingId) && !empty($roomTypeId)) {
                $tariff = $db->table('saiyoojyam_tariffs')
                    ->where('tariffs_building', $buildingId)
                    ->where('tariffs_room_types', $roomTypeId)
                    ->get()
                    ->getRow();
            }

            if (!$tariff && !empty($roomId)) {
                $tariff = $db->table('saiyoojyam_tariffs')
                    ->where('tariffs_rooms', $roomId)
                    ->get()
                    ->getRow();
            }

            $tariffId = $tariff ? (int)$tariff->tariffs_id : 0;
            $admFee   = $tariff ? (float)$tariff->tariffs_admission_fees : 0.00;
            $cautDep  = $tariff ? (float)$tariff->tariffs_caution_deposit : 0.00;

            if ($admFee <= 0 || $cautDep <= 0) {
                $bRow = $db->table('saiyoojyam_building')->where('building_id', $buildingId)->get()->getRow();
                if ($bRow) {
                    if ($admFee <= 0) $admFee = (float)$bRow->building_admission_fees;
                    if ($cautDep <= 0) $cautDep = (float)$bRow->building_caution_deposit;
                }
            }

            $rawAge = trim((string)$this->request->getPost('inmates_age'));

            $data = [
                
                'inmates_name'             => $this->request->getPost('inmates_name'),
                'inmates_age'              => ($rawAge !== '' && is_numeric($rawAge)) ? (int)$rawAge : 0,
                'inmates_building'         => $buildingId,
                'inmates_room_type'        => $roomTypeId,
                'inmates_rooms'            => $roomId,
                'inmates_check_in_date'    => date('Y-m-d',strtotime($check_in_date)),
                'inmates_check_out_date'   => date('Y-m-d',strtotime($check_out_date)),
                'inmates_duration_of_stay' => $this->request->getPost('inmates_duration_of_stay'),
                'inmates_phone_no'         => $this->request->getPost('inmates_phone_no'),
                'inmates_email'            => $email,
                'inmates_whats_app_number' => $this->request->getPost('inmates_whats_app_number'),
                'inmates_guardian_name'    => $this->request->getPost('inmates_guardian_name'),
                'inmates_relation'         => $this->request->getPost('inmates_relation'),
                'inmates_guardian_contact' => $this->request->getPost('inmates_guardian_contact'),
                'inmates_id_proof'         => $idProofName,
                'inmates_photo'            => $photoName,
                'inmates_place_of_work'    => $this->request->getPost('place_of_work'),
                'inmates_tariffs'          => $tariffId,
                'inmates_admission_fee'    => $admFee,
                'inmates_caution_deposit'  => $cautDep,
                'inmates_status'           => 'active',
                'inmates_approved_at'      => date('Y-m-d H:i:s'),
                'inmates_created_at'       => date('Y-m-d H:i:s'),
            ]; 

            $id = $this->common_model->InsertData('saiyoojyam_inmates',$data);

            $inmates_id = new_booking_id($id, 'IN');

            $this->common_model->EditData(array('inmates_uid' =>  $inmates_id),array('inmates_id' => $id),'saiyoojyam_inmates');

            if (!empty($email) && $db->tableExists("saiyoojyam_customers")) {
                $cust = $db->table("saiyoojyam_customers")->where("customer_email", $email)->get()->getRow();
                $now = date('Y-m-d H:i:s');
                if ($cust) {
                    $db->table("saiyoojyam_customers")->where("customer_id", $cust->customer_id)->update([
                        "customer_name"  => $this->request->getPost('inmates_name'),
                        "customer_phone" => $this->request->getPost('inmates_phone_no'),
                        "updated_at"     => $now,
                    ]);
                } else {
                    $db->table("saiyoojyam_customers")->insert([
                        "customer_name"  => $this->request->getPost('inmates_name'),
                        "customer_email" => $email,
                        "customer_phone" => $this->request->getPost('inmates_phone_no'),
                        "created_at"     => $now,
                        "updated_at"     => $now,
                    ]);
                }
            }

            $response['status'] = true;
            $response['msg'] = 'Data Added Successfully';

            echo json_encode($response);
            return;
        
        }

        $data['duration'] = $this->common_model->FetchWhereOrderby('saiyoojyam_duration_of_stay', array('duration_id !=' => 1), 'duration_stay', 'ASC');

        $data['building'] = $this->common_model->FetchAllOrder('saiyoojyam_building','building_name','ASC');

        return view('admin/add_inmates',$data);
    }


    public function Edit($id = null){

        if(empty($id)){
            return redirect()->to(site_url().'Admin/Inmates');
        }

        $data['inmate'] = $this->common_model->SingleRow('saiyoojyam_inmates',array('inmates_id' => $id));

        if(empty($data['inmate'])){

            $flashdata = array(
                'type' => 'error',
                'msg'  => 'Inmate not found',
            );

            $this->session->setFlashdata('alert',$flashdata);

            return redirect()->to(site_url().'Admin/Inmates');
        }

        if ($this->request->getMethod() === 'POST') {

            // Get the uploaded files
            $idProof = $this->request->getFile('inmates_id_proof');
            $photo = $this->request->getFile('inmates_photo');

            $idProofName = $data['inmate']->inmates_id_proof;
            $photoName = $data['inmate']->inmates_photo;

            // Upload directory
            $uploadPath = WRITEPATH . 'uploads/inmates/';

            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0777, true);
            }

            // Handle ID Proof upload
            if ($idProof && $idProof->isValid() && !$idProof->hasMoved()) {
                $idProofName = $idProof->getRandomName();
                $idProof->move($uploadPath, $idProofName);
            }

            // Handle Photo upload
            if ($photo && $photo->isValid() && !$photo->hasMoved()) {
                $photoName = $photo->getRandomName();
                $photo->move($uploadPath, $photoName);
            }

            // Collect other form inputs
            $check_in_date = $this->request->getPost('inmates_check_in_date');

            if(!empty($this->request->getPost('inmates_check_out_date'))){
                $check_out_date = $this->request->getPost('inmates_check_out_date');
            }else{
                $check_out_date = "0000-00-00";
            }

            if($check_out_date != '0000-00-00' && strtotime($check_out_date) <= strtotime($check_in_date)){
                $this->session->setFlashdata('alert', [
                    'type' => 'error',
                    'msg'  => 'Check out date must be after the check in date',
                ]);
                return redirect()->to(site_url('Admin/Inmates/Edit/' . $id));
            }

            $email = trim((string)$this->request->getPost('inmates_email'));
            if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->session->setFlashdata('alert', [
                    'type' => 'error',
                    'msg'  => empty($email) ? 'Email address is required.' : 'Please enter a valid email address.',
                ]);
                return redirect()->to(site_url('Admin/Inmates/Edit/' . $id));
            }

            // Check if email belongs to another active or pending resident (in Edit mode)
            $db = \Config\Database::connect();
            $userId = (int) ($data['inmate']->inmates_user_id ?? 0);

            if (!empty($email)) {
                // 1. Check saiyoojyam_inmates for another active or pending resident with this email
                $conflictInmate = $db->table('saiyoojyam_inmates')
                    ->where('inmates_id !=', $id)
                    ->where('LOWER(inmates_email)', strtolower($email))
                    ->whereIn('inmates_status', ['active', 'pending'])
                    ->get()
                    ->getRow();

                if ($conflictInmate) {
                    $flashdata = [
                        'type' => 'error',
                        'msg'  => "The email '{$email}' is already registered to another resident ({$conflictInmate->inmates_name}, UID: {$conflictInmate->inmates_uid}).",
                    ];
                    $this->session->setFlashdata('alert', $flashdata);
                    return redirect()->to(site_url('Admin/Inmates/Edit/' . $id));
                }

                // 2. Check auth_identities to ensure no unique constraint collision
                if ($db->tableExists('auth_identities')) {
                    $existingIdentity = $db->table('auth_identities')
                        ->where('type', 'email_password')
                        ->where('LOWER(secret)', strtolower($email))
                        ->get()
                        ->getRow();

                    if ($existingIdentity && (int)$existingIdentity->user_id !== $userId) {
                        // Check if that user_id is linked to another active or pending resident
                        $otherResident = $db->table('saiyoojyam_inmates')
                            ->where('inmates_id !=', $id)
                            ->where('inmates_user_id', (int)$existingIdentity->user_id)
                            ->whereIn('inmates_status', ['active', 'pending'])
                            ->get()
                            ->getRow();

                        if ($otherResident) {
                            $flashdata = [
                                'type' => 'error',
                                'msg'  => "The email '{$email}' is already registered to another resident ({$otherResident->inmates_name}, UID: {$otherResident->inmates_uid}).",
                            ];
                            $this->session->setFlashdata('alert', $flashdata);
                            return redirect()->to(site_url('Admin/Inmates/Edit/' . $id));
                        } else {
                            // The identity belongs to a deleted or orphaned account - remove it to free the email
                            $db->table('auth_identities')->where('id', (int)$existingIdentity->id)->delete();
                        }
                    }
                }
            }

            $update_data = [

                'inmates_name'             => $this->request->getPost('inmates_name'),
                'inmates_age'              => $this->request->getPost('inmates_age'),
                'inmates_building'         => $this->request->getPost('inmates_building'),
                'inmates_room_type'        => $this->request->getPost('inmates_room_type'),
                'inmates_rooms'            => $this->request->getPost('inmates_rooms'),
                'inmates_check_in_date'    => date('Y-m-d',strtotime($check_in_date)),
                'inmates_check_out_date'   => date('Y-m-d',strtotime($check_out_date)),
                'inmates_duration_of_stay' => $this->request->getPost('inmates_duration_of_stay'),
                'inmates_phone_no'         => $this->request->getPost('inmates_phone_no'),
                'inmates_email'            => $email,
                'inmates_whats_app_number' => $this->request->getPost('inmates_whats_app_number'),
                'inmates_guardian_name'    => $this->request->getPost('inmates_guardian_name'),
                'inmates_relation'         => $this->request->getPost('inmates_relation'),
                'inmates_guardian_contact' => $this->request->getPost('inmates_guardian_contact'),
                'inmates_id_proof'         => $idProofName,
                'inmates_photo'            => $photoName,
                'inmates_place_of_work'    => $this->request->getPost('place_of_work'),
            ];

            $old_room = $data['inmate']->inmates_rooms;

            $new_room = $this->request->getPost('inmates_rooms');
            $new_building = $this->request->getPost('inmates_building');
            $new_room_type = $this->request->getPost('inmates_room_type');

            if($old_room != $new_room){

                $old_room_row = $this->common_model->SingleRow('saiyoojyam_rooms',array('rooms_id' => $old_room));

                $new_room_row = $this->common_model->SingleRow('saiyoojyam_rooms',array('rooms_id' => $new_room));

                $old_tariff = $this->findTariffForRoom($old_room, !empty($old_room_row) ? $old_room_row->rooms_building : $data['inmate']->inmates_building, !empty($old_room_row) ? $old_room_row->rooms_type : $data['inmate']->inmates_room_type);

                $new_tariff = $this->findTariffForRoom($new_room, !empty($new_room_row) ? $new_room_row->rooms_building : $new_building, !empty($new_room_row) ? $new_room_row->rooms_type : $new_room_type);

                $room_history_data = array(
                    'room_history_inmates_id'      => $id,
                    'room_history_old_room'        => $old_room,
                    'room_history_new_room'        => $new_room,
                    'room_history_old_tariff_price'=> !empty($old_tariff) ? (float)$old_tariff->tariffs_price : 0,
                    'room_history_new_tariff_price'=> !empty($new_tariff) ? (float)$new_tariff->tariffs_price : 0,
                    'room_history_effective_month' => date('Y-m'),
                    'room_history_effective_date'  => date('Y-m-d'),
                    'room_history_created_at'      => date('Y-m-d H:i:s'),
                );

                $this->common_model->InsertData('saiyoojyam_inmate_room_history',$room_history_data);

                if(!empty($new_tariff)){
                    $update_data['inmates_tariffs'] = (int) $new_tariff->tariffs_id;
                }
            } else {
                $cur_tariff = $this->findTariffForRoom($new_room, $new_building, $new_room_type);
                if(!empty($cur_tariff)){
                    $update_data['inmates_tariffs'] = (int) $cur_tariff->tariffs_id;
                }
            }

            $oldCheckout = $data['inmate']->inmates_check_out_date ?? null;
            $newCheckout = $update_data['inmates_check_out_date'] ?? null;

            $this->common_model->EditData($update_data,array('inmates_id' => $id),'saiyoojyam_inmates');

            if (!empty($newCheckout) && $newCheckout !== $oldCheckout) {
                $this->syncCheckoutExtensionRent($id, $oldCheckout, $newCheckout);
            }

            // Sync updated email & name to resident login credentials (auth_identities & saiyoojyam_users)
            $userId = (int) ($data['inmate']->inmates_user_id ?? 0);
            if ($userId <= 0 && !empty($data['inmate']->inmates_email)) {
                $identRow = $db->table('auth_identities')
                    ->where('type', 'email_password')
                    ->where('LOWER(secret)', strtolower($data['inmate']->inmates_email))
                    ->get()
                    ->getRow();
                if ($identRow) {
                    $userId = (int) $identRow->user_id;
                    $db->table('saiyoojyam_inmates')->where('inmates_id', $id)->update(['inmates_user_id' => $userId]);
                }
            }

            if ($userId > 0 && !empty($email)) {
                $now = date('Y-m-d H:i:s');
                try {
                    $currentIdentity = $db->table('auth_identities')
                        ->where('user_id', $userId)
                        ->where('type', 'email_password')
                        ->get()
                        ->getRow();

                    if ($currentIdentity) {
                        // Update existing identity
                        $db->table('auth_identities')
                            ->where('id', (int) $currentIdentity->id)
                            ->update([
                                'secret'     => $email,
                                'updated_at' => $now,
                            ]);
                    } else {
                        // Insert if missing
                        $cleanUser = preg_replace('/[^a-zA-Z0-9]/', '', strtolower($this->request->getPost('inmates_name') ?: 'inmate'));
                        $db->table('auth_identities')->insert([
                            'user_id'     => $userId,
                            'type'        => 'email_password',
                            'name'        => '',
                            'secret'      => $email,
                            'secret2'     => password_hash('Saiy' . rand(100, 999) . '@' . date('y'), PASSWORD_DEFAULT),
                            'force_reset' => 0,
                            'created_at'  => $now,
                            'updated_at'  => $now,
                        ]);
                    }

                    // Update saiyoojyam_users table if present
                    if ($db->tableExists('saiyoojyam_users')) {
                        $db->table('saiyoojyam_users')
                            ->where('users_id', $userId)
                            ->update([
                                'users_email' => $email,
                                'users_name'  => $this->request->getPost('inmates_name'),
                            ]);
                    }
                } catch (\Throwable $e) {
                    log_message('error', 'Failed updating auth_identities on inmate edit: ' . $e->getMessage());
                }
            }

            $flashdata = array(
                'type' => 'success',
                'msg'  => 'Data Updated Successfully',
            );

            $this->session->setFlashdata('alert',$flashdata);

            return redirect()->to(site_url('Admin/Inmates/Edit/'.$id));

        }

        $data['duration'] = $this->common_model->FetchAllOrder('saiyoojyam_duration_of_stay','duration_stay','ASC');

        $data['building'] = $this->common_model->FetchAllOrder('saiyoojyam_building','building_name','ASC');

        $db = \Config\Database::connect();
        $tariffRows = $db->table('saiyoojyam_tariffs')->get()->getResult();
        $tariffRoomIdList = [];
        $tariffRoomTypeList = [];
        foreach ($tariffRows as $tr) {
            if (!empty($tr->tariffs_rooms)) {
                $tariffRoomIdList[] = (int) $tr->tariffs_rooms;
            }
            if (!empty($tr->tariffs_room_types)) {
                $tariffRoomTypeList[(int) $tr->tariffs_building][] = (int) $tr->tariffs_room_types;
            }
        }

        $allRooms = $this->common_model->FetchWhereOrderby('saiyoojyam_rooms',array('rooms_building' => $data['inmate']->inmates_building),'rooms_name','ASC');
        $filteredRooms = [];
        $bId = (int)$data['inmate']->inmates_building;
        $allowedTypes = $tariffRoomTypeList[$bId] ?? [];
        foreach($allRooms as $r){
            if(in_array((int)$r->rooms_type, $allowedTypes, true) || in_array((int)$r->rooms_id, $tariffRoomIdList, true) || (int)$r->rooms_id === (int)($data['inmate']->inmates_rooms ?? 0)){
                $filteredRooms[] = $r;
            }
        }
        $data['rooms'] = $filteredRooms;

        $data['room_history'] = $this->common_model->FetchWhereOrderby('saiyoojyam_inmate_room_history',array('room_history_inmates_id' => $id),'room_history_id','DESC');

        if(!empty($data['room_history'])){

            $room_names = array();

            $all_rooms = $this->common_model->FetchAll('saiyoojyam_rooms');

            foreach($all_rooms as $r){

                $room_names[$r->rooms_id] = $r->rooms_name;
            }

            foreach($data['room_history'] as $rh){

                $rh->old_room_name = isset($room_names[$rh->room_history_old_room]) ? $room_names[$rh->room_history_old_room] : '-';

                $rh->new_room_name = isset($room_names[$rh->room_history_new_room]) ? $room_names[$rh->room_history_new_room] : '-';
            }
        }

        return view('admin/edit_inmates',$data);
    }
    


    public function Image($id, $type){

        $inmate = $this->common_model->SingleRow('saiyoojyam_inmates',array('inmates_id' => $id));

        if(empty($inmate)){
            return redirect()->to(site_url().'Admin/Inmates');
        }

        if($type == 'proof'){
            $file = $inmate->inmates_id_proof;
        }else{
            $file = $inmate->inmates_photo;
        }

        $filePath = WRITEPATH . 'uploads/inmates/' . $file;

        if(!empty($file) && is_file($filePath)){

            $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

            $mime = 'application/octet-stream';

            if(in_array($ext, array('jpg','jpeg'))){
                $mime = 'image/jpeg';
            }
            elseif($ext == 'png'){
                $mime = 'image/png';
            }
            elseif($ext == 'gif'){
                $mime = 'image/gif';
            }
            elseif($ext == 'webp'){
                $mime = 'image/webp';
            }

            header('Content-Type: '.$mime);

            readfile($filePath);

            exit;
        }

        return redirect()->to(site_url().'Admin/Inmates');
    }


    public function Receipt($id = null){
        if(empty($id)){
            return redirect()->to(site_url().'Admin/Inmates');
        }
        
        $data['total_rent_month'] = 0;
$joins = array(
            array(
                'table' => 'saiyoojyam_building',
                'pk'    => 'building_id',
                'fk'    => 'inmates_building',
            ),
            array(
                'table' => 'saiyoojyam_rooms',
                'pk'    => 'rooms_id',
                'fk'    => 'inmates_rooms',
            ),
            
            

        );
       
        $data['inmates'] = $this->common_model->SingleRowJoin('saiyoojyam_inmates',array('inmates_id' => $id),$joins);

        $data['tariffs'] = $this->findTariffForRoom($data['inmates']->inmates_rooms, $data['inmates']->inmates_building, $data['inmates']->inmates_room_type ?? null);
        if (empty($data['tariffs']) && !empty($data['inmates']->inmates_tariffs)) {
            $data['tariffs'] = $this->common_model->SingleRow('saiyoojyam_tariffs', array('tariffs_id' => $data['inmates']->inmates_tariffs));
        }
        
        if(empty($data['tariffs'])){

            $flashdata = array(
                'type' => 'error',
                'msg'  => 'Please Add Tariffs',
            );

            $this->session->setFlashdata('alert',$flashdata);


            return redirect()->to(site_url().'Admin/Inmates');


        }

        // Synchronize invoice rent & balance with inmate's checkout date
        $this->syncInmateCurrentInvoiceWithCheckout($id);

        $data['invoices'] = $this->common_model->FetchWhereOrderby('saiyoojyam_invoice',['invoice_inmates' => $id],'invoice_payment_month','DESC');

        $data['rent_per_month'] = $data['tariffs']->tariffs_price;
        
        //Check if there is any balance remaining from the previous amount
        $data['last_paid_invoice'] = $this->common_model->FetchLastInvoice('saiyoojyam_invoice',array('invoice_inmates' => $id));

        
        //check payment is uptodate
        $check_date = date('Y-m-01');
        
        $data['last_paid_amount'] = $this->common_model->last_payment_month('saiyoojyam_invoice',$id);
        
        //check out date
        $data['inmates_check_out'] = $data['inmates']->inmates_check_out_date;


        //invoice count
        $invoice_count = $this->common_model->checkWhereCount('saiyoojyam_invoice',array('invoice_inmates' => $id));

        

        if(empty($data['invoices'])){

            if(!empty($data['tariffs']->tariffs_price)){

                $check_in_date = $data['inmates']->inmates_check_in_date;

                $join_y = date('Y', strtotime($check_in_date));

                $join_m = date('m', strtotime($check_in_date));

                $join_day = (int) date('j', strtotime($check_in_date));

                $join_month_days = cal_days_in_month(CAL_GREGORIAN, $join_m, $join_y);

                // 1. If the person comes on or before 5th: full month rent
                if($join_day <= 5){

                    $data['payment_month'] = date('Y-m-01', strtotime($check_in_date));

                    $effective_tariff = $this->getEffectiveTariff($id, $data['payment_month']);

                    $data['rent_per_month'] = !empty($effective_tariff) ? $this->getApplicableRent($effective_tariff->tariffs_id,$data['payment_month'],$effective_tariff->tariffs_price) : $data['tariffs']->tariffs_price;

                    $monthly_rent = $this->getSplitMonthRent($id, $data['payment_month'], $data['rent_per_month']);

                    $data['rent_per_month'] = $monthly_rent;

                // 2. Until 20th of a month: collect rent from the joining date till end of the month
                // Rent/day = (monthly rent) / (No. of days in the month)
                }elseif($join_day <= 20){

                    $data['payment_month'] = date('Y-m-01', strtotime($check_in_date));

                    $effective_tariff = $this->getEffectiveTariff($id, $data['payment_month']);

                    $data['rent_per_month'] = !empty($effective_tariff) ? $this->getApplicableRent($effective_tariff->tariffs_id,$data['payment_month'],$effective_tariff->tariffs_price) : $data['tariffs']->tariffs_price;

                    $monthly_rent = $this->getSplitMonthRent($id, $data['payment_month'], $data['rent_per_month']);

                    $data['rent_per_month'] = $monthly_rent;

                    $stay_days = $join_month_days - $join_day + 1;

                    $per_day   = $monthly_rent / $join_month_days;

                    $monthly_rent = round($stay_days * $per_day, 2);

                // 3. From 21st: Rent = Rent for the days left in current month + next month rent
                }else{

                    $data['payment_month'] = date('Y-m-01', strtotime('first day of next month', strtotime($check_in_date)));

                    $effective_tariff = $this->getEffectiveTariff($id, $data['payment_month']);

                    $data['rent_per_month'] = !empty($effective_tariff) ? $this->getApplicableRent($effective_tariff->tariffs_id,$data['payment_month'],$effective_tariff->tariffs_price) : $data['tariffs']->tariffs_price;

                    $monthly_rent = $this->getSplitMonthRent($id, $data['payment_month'], $data['rent_per_month']);

                    $data['rent_per_month'] = $monthly_rent;

                    // add the join month stay days rent into the next month invoice
                    $join_effective_tariff = $this->getEffectiveTariff($id, $check_in_date);

                    $join_rent = !empty($join_effective_tariff) ? $this->getApplicableRent($join_effective_tariff->tariffs_id,$check_in_date,$join_effective_tariff->tariffs_price) : $data['tariffs']->tariffs_price;

                    $stay_days = $join_month_days - $join_day + 1;

                    $per_day   = $join_rent / $join_month_days;

                    $monthly_rent = $monthly_rent + round($stay_days * $per_day, 2);

                }

                if (!empty($data['inmates_check_out']) && $data['inmates_check_out'] != '0000-00-00') {
                    $co_ym = date('Y-m', strtotime($data['inmates_check_out']));
                    $pm_ym = date('Y-m', strtotime($data['payment_month']));
                    if ($co_ym == $pm_ym) {
                        if ($join_day >= 21) {
                            $next_month_vacating = $this->getVacatingRent($data['rent_per_month'], $data['payment_month'], $data['inmates_check_out'], $check_in_date);
                            $join_partial = $monthly_rent - $data['rent_per_month'];
                            $monthly_rent = round(max(0, $join_partial) + $next_month_vacating, 2);
                        } else {
                            $monthly_rent = $this->getVacatingRent($data['rent_per_month'], $data['payment_month'], $data['inmates_check_out'], $check_in_date);
                        }
                    } elseif ($join_day >= 21 && $co_ym == date('Y-m', strtotime($check_in_date))) {
                        $join_effective_tariff = $this->getEffectiveTariff($id, $check_in_date);
                        $join_rent = !empty($join_effective_tariff) ? $this->getApplicableRent($join_effective_tariff->tariffs_id, $check_in_date, $join_effective_tariff->tariffs_price) : $data['tariffs']->tariffs_price;
                        $monthly_rent = $this->getVacatingRent($join_rent, date('Y-m-01', strtotime($check_in_date)), $data['inmates_check_out'], $check_in_date);
                        $data['payment_month'] = date('Y-m-01', strtotime($check_in_date));
                    }
                }

                $data['rent_per_month'] = $monthly_rent;

                $total_rent_month  = $monthly_rent + $data['tariffs']->tariffs_caution_deposit + $data['tariffs']->tariffs_admission_fees;

                $data['total_rent_month'] = number_format($total_rent_month, 2, '.', ',');

            }

        }else{
           

            if(!empty($data['last_paid_amount']) && $data['last_paid_amount'] < $check_date){

                $date = new \DateTime($data['last_paid_amount']);

                $final = $date->modify('+1 month');

                $data['payment_month'] = $final->format('Y-m-1');

                $effective_tariff = $this->getEffectiveTariff($id, $data['payment_month']);

                $data['rent_per_month'] = !empty($effective_tariff) ? $this->getApplicableRent($effective_tariff->tariffs_id,$data['payment_month'],$effective_tariff->tariffs_price) : $data['tariffs']->tariffs_price;

               

                $year = date('Y', strtotime($data['payment_month']));

                $month = date('m', strtotime($data['payment_month']));

                $days_in_a_month = cal_days_in_month(CAL_GREGORIAN,$month,$year);

                //$monthly_rent = $data['tariffs']->tariffs_price * $days_in_a_month;
                
                $monthly_rent = $this->getSplitMonthRent($id, $data['payment_month'], $data['rent_per_month']);

                $data['rent_per_month'] = $monthly_rent;

                $monthly_rent = $this->getVacatingRent($monthly_rent, $data['payment_month'], $data['inmates_check_out'], $data['inmates']->inmates_check_in_date);

                $data['rent_per_month'] = $monthly_rent;

                $invoice_single = $this->common_model->FetchLastInvoice('saiyoojyam_invoice',array('invoice_inmates' => $id));

                if($invoice_single->invoice_status == 3){
 
                    $monthly_rent = $monthly_rent - $invoice_single->invoice_advance;

                }

                if($invoice_single->invoice_status == 2){
                    
                    //$balace_amount = $invoice_single->invoice_total - $invoice_single->invoice_paid_amount;

                    $balace_amount  = $invoice_single->invoice_balance;

                    $monthly_rent = $monthly_rent + $balace_amount;
                }

                $monthly_rent = round($monthly_rent);
              
                $data['total_rent_month'] = number_format($monthly_rent, 2, '.', ',');

            }


        }

        //room effective for the displayed payment month
        $payment_month_for_room = !empty($data['payment_month']) ? $data['payment_month'] : date('Y-m-01');

        $effective_room_id = $this->getEffectiveRoomId($id, $payment_month_for_room);

        $effective_room = $this->common_model->SingleRow('saiyoojyam_rooms', array('rooms_id' => $effective_room_id));

        if (!empty($effective_room)) {
            $data['effective_room_name'] = $effective_room->rooms_name;
            $effective_building = $this->common_model->SingleRow('saiyoojyam_building', array('building_id' => $effective_room->rooms_building));
            $data['effective_building_name'] = !empty($effective_building) ? $effective_building->building_name : $data['inmates']->building_name;
        } else {
            $data['effective_room_name'] = $data['inmates']->rooms_name;
            $data['effective_building_name'] = $data['inmates']->building_name;
        }

        return view('admin/view_receipt',$data);
    }


    public function AddReceipt(){

        if ($this->request->getMethod() === 'POST') {

            $current_date = date('Y-m-d');

            $single_invoice = $this->common_model->SingleRow('saiyoojyam_invoice',array('invoice_inmates' => $this->request->getPost('inmates_id')));

            $inmates = $this->common_model->SingleRow('saiyoojyam_inmates',array('inmates_id' => $this->request->getPost('inmates_id')));

            // check first payment or not
            if(empty($single_invoice)){
                
                $join_day = (int) date('j', strtotime($inmates->inmates_check_in_date));

                // From 21st, payment month is next month
                if($join_day >= 21){

                    $payment_month = date('Y-m-01', strtotime('first day of next month', strtotime($inmates->inmates_check_in_date)));

                }else{

                    $payment_month = date('Y-m-01', strtotime($inmates->inmates_check_in_date));
                }

                //update caution deposit and admission fee 

                $caution_check = $this->request->getPost('caution_check');

                $admission_check = $this->request->getPost('admission_check');

                if($caution_check == 1){
                     
                    $caution_deposit = $this->request->getPost('caution_deposit');

                }
                else{

                    $caution_deposit = "";
                }
          
                if($admission_check == 2){

                    $admission_fees = $this->request->getPost('admission_fees');
                }
                else{

                    $admission_fees = "";
                }

                $update = [

                    'inmates_caution_deposit' => $caution_deposit,
                    'inmates_admission_fee'   => $admission_fees,

                ];

            
                $this->common_model->EditData($update,array('inmates_id' => $this->request->getPost('inmates_id')),'saiyoojyam_inmates');


            }else{
              

                $last_paid_amount = $this->common_model->last_payment_month('saiyoojyam_invoice',$this->request->getPost('inmates_id'));
                $check_date = date('Y-m-01');

                if (!empty($last_paid_amount) && $last_paid_amount < $check_date) {

                    $date = new \DateTime($last_paid_amount); 
                    $final = $date->modify('+1 month');
                    $payment_month = $final->format('Y-m-1');
 
                } else {
                    $payment_month = !empty($last_paid_amount) ? $last_paid_amount : date('Y-m-01');
                } 
               
              
            }

            
            //add invoice

            $advance_amount = "";

            $balance_amount ="";

            $current_amount ="";

            $prv_status    = "";

            $balance_amt ="";

            $invoice_balance_amt = "";

            $invoice_paid_amt = "";
           

            $total_amount = str_replace(',','',$this->request->getPost('total_amount'));
            
            if(!empty($this->request->getPost('paid_amount'))){
               
                $paid_amount = str_replace(',','',$this->request->getPost('paid_amount'));


                if($paid_amount < $total_amount){
                 
                    $status = 2;

                    $balance_amount = $total_amount - $paid_amount ;

                }

                elseif($paid_amount > $total_amount){

                    $status = 3;

                    $advance_amount = $paid_amount - $total_amount;

                }else{

                    $status =  1;
                }
               


            }else{

               $paid_amount = $total_amount;

               $status =  1;

            }

            //Check if there is any balance remaining from the previous amount
            
            $last_paid_invoice = $this->common_model->FetchLastInvoice('saiyoojyam_invoice',array('invoice_inmates' => $this->request->getPost('inmates_id')));

            if(!empty($last_paid_invoice)){

                
            
                if($last_paid_invoice->invoice_status == 2){


                    if($paid_amount > $last_paid_invoice->invoice_balance){

                        $balance_amt    = $paid_amount - $last_paid_invoice->invoice_balance;

                        $total_amount   = $total_amount - $last_paid_invoice->invoice_balance;

                        $paid_amount    = $balance_amt;

                        $prv_status     = 1;
                         
                        $current_amount = $last_paid_invoice->invoice_balance;

                        $invoice_balance_amt = 0.00;

                        $invoice_paid_amt = $last_paid_invoice->invoice_total;

                    }

                    elseif($paid_amount < $last_paid_invoice->invoice_balance){
                         
                        $balance_amt  = $last_paid_invoice->invoice_balance - $paid_amount;

                        $current_amount = $paid_amount;

                        $paid_amount = 0;

                        $prv_status   = 2;

                        $invoice_balance_amt = $balance_amt;

                        $invoice_paid_amt = $last_paid_invoice->invoice_paid_amount + $current_amount;
                    }
                    
                    else{
                        
                        if($paid_amount == $last_paid_invoice->invoice_balance){

                            $current_amount = $paid_amount;

                            $paid_amount = 0;

                            $prv_status   = 1;

                            $invoice_balance_amt = 0.00;

                            $invoice_paid_amt = $last_paid_invoice->invoice_total;

                        }
                       
                    }

                    if($paid_amount < $total_amount){
                 
                        $status = 2;

                        
                    }

                    elseif($paid_amount > $total_amount){

                        $status = 3;


                    }
	
                    else{

                        $status =  1;
                    }
                    

                    $prv_history_data = [

                        'history_invoice_id'  => $last_paid_invoice->invoice_id,

                        'history_paid_date'   => date('Y-m-d'),

                        'history_paid_amount' => $current_amount,
                    ];

                    $this->common_model->InsertData('saiyoojyam_invoice_history',$prv_history_data);

                    $prv_data = [

                        'invoice_status'       => $prv_status,

                        'invoice_balance'      => $invoice_balance_amt,

                        'invoice_paid_amount'  => $invoice_paid_amt,
    
                    ];


                    $this->common_model->EditData($prv_data,array('invoice_id' => $last_paid_invoice->invoice_id),'saiyoojyam_invoice');

                }

            }

            if($paid_amount !=0){

                //insert data
                $data = [
                    
                    'invoice_rent'          => str_replace(',','',$this->request->getPost('one_month_amount')),
                    'invoice_total'         => $total_amount,
                    'invoice_paid_amount'   => $paid_amount,
                    'invoice_balance'       => $balance_amount,
                    'invoice_advance'       => $advance_amount,
                    'invoice_inmates'       => $this->request->getPost('inmates_id'),
                    'invoice_paid_date'     => $current_date,
                    'invoice_payment_month' => $payment_month,
                    'invoice_status'        => $status,
                
                ]; 

                $id = $this->common_model->InsertData('saiyoojyam_invoice',$data);

                //partially paid  cond

                $invoice_data = $this->common_model->SingleRow('saiyoojyam_invoice',array('invoice_id' => $id));

                if($invoice_data->invoice_status == 2){

                    $history_data = [
                    
                        'history_paid_amount'   => $paid_amount,
                    
                        'history_paid_date'     => $current_date,
                        
                        'history_invoice_id'    => $invoice_data->invoice_id,
                
                    ]; 

                    $id = $this->common_model->InsertData('saiyoojyam_invoice_history',$history_data);

                }

            }



            //check payment is up to date
            $last_paid_amount1 = $this->common_model->last_payment_month('saiyoojyam_invoice',$this->request->getPost('inmates_id'));
            $response['last_month_balance'] = "";
            if(!empty($last_paid_amount1)){

                $check_date = date('Y-m-01');
               
                if($last_paid_amount1 >= $check_date){

                    $response['payment'] = 1;
                     
                    $response['payment_month1'] = "";

                    $response['rent_per_day'] = "";

                    $response['monthly rent'] = "";

                }
                else{

                    $is_checkout_paid = false;
                    if (!empty($inmates->inmates_check_out_date) && $inmates->inmates_check_out_date != '0000-00-00') {
                        $oldDate = $inmates->inmates_check_out_date;
                        $date = new DateTime($oldDate);
                        $date->setDate($date->format('Y'), $date->format('m'), 01);
                        $newCheckDate = $date->format('Y-m-d');

                        if ($last_paid_amount1 >= $newCheckDate) {
                            $is_checkout_paid = true;
                        }
                    }

                    if($is_checkout_paid){

                        $response['payment'] = 1;
                     
                        $response['payment_month1'] = "";

                        $response['rent_per_day'] = "";

                        $response['monthly rent'] = "";


                    }else{

                        $response['payment'] = 0;

                        $date1 = new \DateTime($last_paid_amount1); 
                        $final1 = $date1->modify('+1 month');
                        $payment_month1 = $final1->format('Y-m-1');

                        $year = date('Y', strtotime($payment_month1));
                        $month = date('m', strtotime($payment_month1));
                        $days_in_a_month = cal_days_in_month(CAL_GREGORIAN,$month,$year);

                        
                        $effective_tariff = $this->getEffectiveTariff($this->request->getPost('inmates_id'), $payment_month1);

                        if(empty($effective_tariff)){

                            $effective_tariff = $this->findTariffForRoom($inmates->inmates_rooms, $inmates->inmates_building, $inmates->inmates_room_type ?? null);
                        }
    
                        $response['payment_month1'] = date('M-Y',strtotime($payment_month1));

                        // Calculate effective room and building for the new payment month
                        $effective_room_id = $this->getEffectiveRoomId($this->request->getPost('inmates_id'), $payment_month1);
                        $effective_room = $this->common_model->SingleRow('saiyoojyam_rooms', array('rooms_id' => $effective_room_id));

                        if (!empty($effective_room)) {
                            $response['effective_room_name'] = $effective_room->rooms_name;
                            $effective_building = $this->common_model->SingleRow('saiyoojyam_building', array('building_id' => $effective_room->rooms_building));
                            $response['effective_building_name'] = !empty($effective_building) ? $effective_building->building_name : '';
                        } else {
                            $orig_room = $this->common_model->SingleRow('saiyoojyam_rooms', array('rooms_id' => $inmates->inmates_rooms));
                            $orig_building = $this->common_model->SingleRow('saiyoojyam_building', array('building_id' => $inmates->inmates_building));
                            $response['effective_room_name'] = !empty($orig_room) ? $orig_room->rooms_name : '';
                            $response['effective_building_name'] = !empty($orig_building) ? $orig_building->building_name : '';
                        }

                        $rent_per_day = !empty($effective_tariff) ? $this->getApplicableRent($effective_tariff->tariffs_id,$payment_month1,$effective_tariff->tariffs_price) : 0;

                        //$monthly_rent = $inmates->tariffs_price * $days_in_a_month;

                        $monthly_rent = $this->getSplitMonthRent($this->request->getPost('inmates_id'), $payment_month1, $rent_per_day);

                        $response['rent_per_day'] = $monthly_rent;

                        $monthly_rent = $this->getVacatingRent($monthly_rent, $payment_month1, $inmates->inmates_check_out_date, $inmates->inmates_check_in_date);
                        $response['rent_per_day'] = $monthly_rent;

                        $invoice_last = $this->common_model->FetchLastInvoice('saiyoojyam_invoice',array('invoice_inmates' =>  $this->request->getPost('inmates_id')));

                        if(!empty($invoice_last)){

                            if($invoice_last->invoice_status == 3){
            
                                $monthly_rent = $monthly_rent - $invoice_last->invoice_advance;

                            }

                            if($invoice_last->invoice_status == 2){
                                
                                
                                $balace_amount  = $invoice_last->invoice_balance;

                                $monthly_rent = $monthly_rent + $balace_amount;

                                $response['last_month_balance'] = $balace_amount;
                                  

                            }

                        }

                        $monthly_rent = round($monthly_rent);
                      
                        $response['monthly_rent'] = number_format($monthly_rent, 2, '.', ',');

                        

                    }


                }

            }
            
            
            //payment details fetch
            $invoices = $this->common_model->FetchWhereOrderby('saiyoojyam_invoice',['invoice_inmates' => $this->request->getPost('inmates_id')],'invoice_payment_month','DESC');

            $response['payment_data'] = "";

            $ciDay = !empty($inmates->inmates_check_in_date) ? (int)date('j', strtotime($inmates->inmates_check_in_date)) : 0;
            $ciMonthDate = !empty($inmates->inmates_check_in_date) ? date('Y-m-01', strtotime($inmates->inmates_check_in_date)) : '';
            $nextMonthDate = !empty($inmates->inmates_check_in_date) ? date('Y-m-01', strtotime('first day of next month', strtotime($inmates->inmates_check_in_date))) : '';

            foreach($invoices as $invoice){

                $tablePayMonthDisplay = date('M-Y', strtotime($invoice->invoice_payment_month));
                if ($ciDay >= 21 && $invoice->invoice_payment_month == $nextMonthDate) {
                    $tablePayMonthDisplay = date('M-Y', strtotime($ciMonthDate)) . ' & ' . date('M-Y', strtotime($invoice->invoice_payment_month));
                }

                $printUrl = base_url('Admin/Inmates/Print/' . $inmates->inmates_id . '?invoice_id=' . $invoice->invoice_id);

                $response['payment_data'] .= "<tr>
                        <td data-order='".$invoice->invoice_payment_month."'>".$tablePayMonthDisplay."</td>
                        <td>".$invoice->invoice_paid_date."</td>
                        <td>".$invoice->invoice_total."</td>
                        <td>".$invoice->invoice_paid_amount."</td>";
                        

                        if($invoice->invoice_status == 1){ 

                          $response['payment_data'] .= "<td><span class='btn btn-success'>Fully Paid</span></td>";

                        } elseif($invoice->invoice_status == 2){ 

                          $response['payment_data'] .= "<td><span class='btn btn-warning partiall_paid_clz' data-id=".$invoice->invoice_id." data-total=".$invoice->invoice_total." data-paid=".$invoice->invoice_paid_amount.">Partially Paid</span></td>";

                         
                        } elseif($invoice->invoice_status == 3){

                          $response['payment_data'] .= "<td><span class='btn btn-info'>Advance Paid</span></td>";

                        } 

                        $response['payment_data'] .="<td><span class='btn history_btn history_clz' data-history=".$invoice->invoice_id.">History</span></td>";

                        $response['payment_data'] .="<td>
                          <a href='".$printUrl."' target='_blank' class='btn btn-sm btn-icon btn-outline-secondary p-1' title='Print Invoice'>
                            <i class='icon-base bx bx-printer' style='font-size:17px;'></i>
                          </a>
                        </td>";
                      
                $response['payment_data'] .= "</tr>";
            }

           
            $response['status'] = true;
            $response['msg'] = 'Status Updated';

            echo json_encode($response);
            return;


        }


    }

    public function RentalDetails(){

        $data['month'] = $this->common_model->FetchAllOrder('saiyoojyam_month','month_id','ASC');

        $data['building'] = $this->common_model->FetchAllOrder('saiyoojyam_building','building_name','ASC'); 

        $year = date('Y'); 

        $date_start = "$year-01-01";

        $date_end   = "$year-12-31";

        $data['inmates'] = $this->common_model->inmatesMonthRent($date_start,$date_end);

        return view('admin/imates_rent_details',$data);
    }

    public function History(){

        if($this->request->getMethod() === 'POST') {

            $current_date = date('Y-m-d');

            $data = [
                
                'history_paid_amount'      => str_replace(',','',$this->request->getPost('paid_amount')),

                'history_invoice_id'       => $this->request->getPost('invoice_id'),

                'history_paid_date'        => $current_date,
            
            ]; 

            $id = $this->common_model->InsertData('saiyoojyam_invoice_history',$data);

            $invoice_data = $this->common_model->SingleRow('saiyoojyam_invoice',array('invoice_id' => $this->request->getPost('invoice_id')));


            $paid_amount = $invoice_data->invoice_paid_amount + str_replace(',','',$this->request->getPost('paid_amount'));


            if($this->request->getPost('paid_amount') > $invoice_data->invoice_balance){

                $balance_amount = "0.00";
            }
            elseif($this->request->getPost('paid_amount') < $invoice_data->invoice_balance){

                $balance_amount =  $invoice_data->invoice_balance - $this->request->getPost('paid_amount');

            }
            else{

                $balance_amount = "0.00";
            }



            $invoice_update = [
                
                'invoice_paid_amount'   => $paid_amount,

                'invoice_balance'       => $balance_amount

            ];

            $this->common_model->EditData($invoice_update,array('invoice_id' => $this->request->getPost('invoice_id')),'saiyoojyam_invoice');

            $invoice_data1 = $this->common_model->SingleRow('saiyoojyam_invoice',array('invoice_id' => $this->request->getPost('invoice_id')));
           

            if((int)$invoice_data1->invoice_total === (int)$invoice_data1->invoice_paid_amount){
               

                $status_update = [
                
                    'invoice_status'  => 1

                ];

                $this->common_model->EditData($status_update,array('invoice_id' => $this->request->getPost('invoice_id')),'saiyoojyam_invoice');

            } 


            if((int)$invoice_data1->invoice_total < (int)$invoice_data1->invoice_paid_amount){


                $status_update = [
                
                    'invoice_status'  => 3

                ];

                $this->common_model->EditData($status_update,array('invoice_id' => $this->request->getPost('invoice_id')),'saiyoojyam_invoice');

            }

            
            


            $flashdata = array(

                    'type' => 'success',
                    'msg'  => 'Data Updated Successfully',
                );
        
            $this->session->setFlashdata('alert',$flashdata);



        }

        return redirect()->to(site_url('Admin/Inmates/Receipt/'.$invoice_data->invoice_inmates));

    }


    public function viewHistory(){
           
        $invoice_id = $this->request->getPost('ID');

        $invoice_history = $this->common_model->FetchWhere('saiyoojyam_invoice_history',array('history_invoice_id' => $invoice_id));


        if(!empty($invoice_history)){

            $response['history_html'] = "";

            foreach($invoice_history as $inv_hist){

            $response['history_html'] .= "<tr>
                                            <td>".date('d-m-Y',strtotime($inv_hist->history_paid_date))."</td>
                                            <td>".$inv_hist->history_paid_amount."</td>
                                        </tr>";
            }


            $response['status'] = true;

        }else{
          
            $response['status'] = false;

        }

        echo json_encode($response);

        return;

    }


    public function Print($id = null)
    {
        if (empty($id)) {
            $id = $this->request->getGet('id') ?? $this->request->getGet('inmates_id');
        }

        $invoiceId = $this->request->getGet('invoice_id');

        $mpdf = new \Mpdf\Mpdf([
            'margin_top' => 10,
            'margin_bottom' => 10,
            'margin_left' => 10,
            'margin_right' => 10,
        ]);

        $db = \Config\Database::connect();
        $inmate = null;
        $invRow = null;

        // If an explicit invoice_id query param was passed, load that invoice first
        if (!empty($invoiceId)) {
            $invRow = $db->table('saiyoojyam_invoice')->where('invoice_id', (int) $invoiceId)->get()->getRow();
            if ($invRow && empty($id)) {
                $id = $invRow->invoice_inmates;
            }
        }

        // Try to load inmate
        if (!empty($id)) {
            $inmate = $db->table('saiyoojyam_inmates')->where('inmates_id', (int) $id)->get()->getRow();
        }

        // If inmate not found by ID, maybe $id passed was an invoice_id
        if (!$inmate && !empty($id)) {
            $maybeInv = $db->table('saiyoojyam_invoice')->where('invoice_id', (int) $id)->get()->getRow();
            if ($maybeInv) {
                $invRow = $maybeInv;
                $inmate = $db->table('saiyoojyam_inmates')->where('inmates_id', (int) $invRow->invoice_inmates)->get()->getRow();
            }
        }

        // If invoice not yet loaded and inmate is found, fetch matching or latest invoice
        if (!$invRow && $inmate) {
            $invRow = $db->table('saiyoojyam_invoice')
                ->where('invoice_inmates', (string) $inmate->inmates_id)
                ->orderBy('invoice_id', 'DESC')
                ->get()->getRow();
        }

        $guestName = $inmate ? $inmate->inmates_name : 'Guest';
        $guestPhone = $inmate ? $inmate->inmates_phone_no : '';
        $joinDate = $inmate ? $inmate->inmates_check_in_date : date('Y-m-d');
        $inmateUid = $inmate ? $inmate->inmates_uid : '';
        $building = 'Saiyoojyam Ladies Hostel';
        $room = 'Room';
        $buildingHeaderName = 'Saiyoojyam Ladies Hostel';
        $buildingAddressHtml = 'Prathibha Layout, Second Cross Road,<br>Block Panchayath Office Road, Kusumagiri P.O, Kakkanad, Kochi';
        $buildingContact = '';

        if ($inmate) {
            $bRow = $db->table('saiyoojyam_building')->where('building_id', (int) $inmate->inmates_building)->get()->getRow();
            if ($bRow) {
                $building = $bRow->building_name;
                $buildingHeaderName = !empty($bRow->building_name) ? $bRow->building_name : 'Saiyoojyam Ladies Hostel';
                if (!empty($bRow->building_address)) {
                    $buildingAddressHtml = nl2br(htmlspecialchars($bRow->building_address));
                }
                if (!empty($bRow->building_whatsapp)) {
                    $buildingContact = $bRow->building_whatsapp;
                }
            }
            $rRow = $db->table('saiyoojyam_rooms')->where('rooms_id', (int) $inmate->inmates_rooms)->get()->getRow();
            if ($rRow) {
                $room = 'Room ' . $rRow->rooms_name;
            }
        }

        $paymentMonth = date('Y-m-01');
        $invoiceTotal = 0.0;
        $paidAmount = 0.0;
        $balanceAmount = 0.0;
        $advanceAmount = 0.0;
        $status = 1;
        $invoiceNo = $invRow ? $invRow->invoice_id : '';
        $invoicePaidDate = $invRow ? $invRow->invoice_paid_date : date('Y-m-d');

        $cautionDeposit = $inmate ? (float) $inmate->inmates_caution_deposit : 0.0;
        $admissionFees = $inmate ? (float) $inmate->inmates_admission_fee : 0.0;

        if ($invRow) {
            $paymentMonth   = $invRow->invoice_payment_month;
            $invoiceTotal   = (float) $invRow->invoice_total;
            $paidAmount     = (float) $invRow->invoice_paid_amount;
            $balanceAmount  = (float) $invRow->invoice_balance;
            $advanceAmount  = (float) $invRow->invoice_advance;
            $status         = (int) $invRow->invoice_status;
        } else {
            // Fallback if no invoice exists yet (e.g. preview)
            $tRow = ($inmate && !empty($inmate->inmates_tariffs)) ? $db->table('saiyoojyam_tariffs')->where('tariffs_id', (int) $inmate->inmates_tariffs)->get()->getRow() : null;
            $rentRate = $tRow ? (float) $tRow->tariffs_price : 0.0;
            $invoiceTotal = $rentRate + $cautionDeposit + $admissionFees;
            $paidAmount = $invoiceTotal;
            $balanceAmount = 0.0;
            $status = 1;
        }

        // Determine if caution deposit and admission fee belong on this specific invoice
        // They are one-time fees applicable ONLY to the first admission invoice
        $isFirstInvoice = false;
        if ($invRow && $inmate) {
            $firstInv = $db->table('saiyoojyam_invoice')
                ->where('invoice_inmates', (string) $inmate->inmates_id)
                ->orderBy('invoice_id', 'ASC')
                ->get()->getRow();
            if ($firstInv && (int)$firstInv->invoice_id === (int)$invRow->invoice_id) {
                $isFirstInvoice = true;
            }
        } elseif (!$invRow && $inmate) {
            $isFirstInvoice = true;
        }

        if ($isFirstInvoice && ($cautionDeposit > 0 || $admissionFees > 0)) {
            $displayCaution = $cautionDeposit;
            $displayAdmission = $admissionFees;
            $displayRent = max(0.0, $invoiceTotal - ($displayCaution + $displayAdmission));
            if ($displayRent == 0 && $invRow && (float)$invRow->invoice_rent > 0) {
                $displayRent = (float)$invRow->invoice_rent;
            }
        } else {
            $displayCaution = 0.0;
            $displayAdmission = 0.0;
            // On regular recurring invoices, if invoice_rent was corrupted by the duplicate input name bug to equal balance, fall back to invoiceTotal
            if ($invRow) {
                $rentInDb = (float)$invRow->invoice_rent;
                if ($rentInDb > 0 && ($rentInDb != $balanceAmount || $balanceAmount == 0)) {
                    $displayRent = $rentInDb;
                } else {
                    $displayRent = $invoiceTotal;
                }
            } else {
                $displayRent = $invoiceTotal;
            }
        }

        $paymentMonthDisplay = date('F Y', strtotime($paymentMonth));
        if ($inmate) {
            $joinDay = (int)date('j', strtotime($joinDate));
            $nextMonthDate = date('Y-m-01', strtotime('first day of next month', strtotime($joinDate)));
            if ($joinDay >= 21 && $paymentMonth == $nextMonthDate) {
                $paymentMonthDisplay = date('F Y', strtotime($joinDate)) . ' & ' . date('F Y', strtotime($paymentMonth));
            }
        }

        // Status badge label and styling
        $statusText = 'Fully Paid';
        $statusColor = '#2e7d32'; // green
        if ($status == 2) {
            $statusText = 'Partially Paid';
            $statusColor = '#e65100'; // orange
        } elseif ($status == 3) {
            $statusText = 'Advance Paid';
            $statusColor = '#1565c0'; // blue
        } elseif ($status == 0) {
            $statusText = 'Unpaid';
            $statusColor = '#c62828'; // red
        }

        $logo = base_url('assets/admin/img/logo.png');

        $html = '
    <html>
    <head><meta charset="utf-8"></head>
    <body style="font-family: DejaVu Sans, sans-serif; font-size: 13px; color: #2c3e50;">

    <!-- FULL BORDER WRAPPER -->
    <div style="border: 1px solid #ddd; padding: 20px; height: 100%; box-sizing: border-box;">

        <!-- Header -->
        <div style="text-align: center; margin-bottom: 15px;">
            <img src="' . $logo . '" style="height: 50px; margin-bottom: 6px;">
            <h2 style="margin: 2px 0 4px 0; font-size: 20px; color: #1e293b; font-weight: bold;">' . htmlspecialchars($buildingHeaderName) . '</h2>
            <div style="font-size: 11px; color: #555; line-height: 1.4;">
                ' . $buildingAddressHtml . '
                ' . (!empty($buildingContact) ? '<br><span>Phone / WhatsApp: ' . htmlspecialchars($buildingContact) . '</span>' : '') . '
            </div>
        </div>

        <hr style="border: none; border-top: 1px solid #aaa; margin-bottom: 15px;">

        <!-- Title & Meta -->
        <div style="text-align: center; margin-bottom: 15px;">
            <h3 style="margin: 0; font-size: 18px; text-transform: uppercase; letter-spacing: 0.5px;">INVOICE & RECEIPT</h3>
            <div style="font-size: 12px; color: #555; margin-top: 5px;">
                ' . ($invoiceNo ? 'Invoice No: <strong>#INV-' . htmlspecialchars($invoiceNo) . '</strong> &nbsp;|&nbsp; ' : '') . '
                ' . ($inmateUid ? 'Booking ID: <strong>' . htmlspecialchars($inmateUid) . '</strong>' : '') . '
                ' . ($invoicePaidDate && $invoicePaidDate != '0000-00-00' ? ' &nbsp;|&nbsp; Date: <strong>' . date('d M Y', strtotime($invoicePaidDate)) . '</strong>' : '') . '
            </div>
        </div>

        <!-- Personal Info -->
        <div style="border: 1px solid #ccc; padding: 10px; margin-bottom: 12px; background-color: #f9f9f9;">
            <h4 style="margin: 0 0 8px; font-size: 13px; text-transform: uppercase; color: #374151;">Personal Details</h4>
            <table style="width: 100%; font-size: 12px;">
                <tr>
                    <td style="padding: 4px; width: 25%; font-weight: bold; color: #555;">Name</td>
                    <td style="padding: 4px; color: #111;">' . htmlspecialchars($guestName) . '</td>
                    ' . (!empty($guestPhone) ? '<td style="padding: 4px; width: 20%; font-weight: bold; color: #555;">Phone</td><td style="padding: 4px; color: #111;">' . htmlspecialchars($guestPhone) . '</td>' : '<td></td><td></td>') . '
                </tr>
                <tr>
                    <td style="padding: 4px; font-weight: bold; color: #555;">Join Date</td>
                    <td style="padding: 4px; color: #111;">' . date('d M Y', strtotime($joinDate)) . '</td>
                    <td style="padding: 4px; font-weight: bold; color: #555;">Payment Month</td>
                    <td style="padding: 4px; color: #111;">' . $paymentMonthDisplay . '</td>
                </tr>
            </table>
        </div>

        <!-- Room Info -->
        <div style="border: 1px solid #ccc; padding: 10px; margin-bottom: 12px; background-color: #fdfdfd;">
            <h4 style="margin: 0 0 8px; font-size: 13px; text-transform: uppercase; color: #374151;">Room Details</h4>
            <table style="width: 100%; font-size: 12px;">
                <tr>
                    <td style="padding: 4px; width: 25%; font-weight: bold; color: #555;">Building</td>
                    <td style="padding: 4px; color: #111;">' . htmlspecialchars($building) . '</td>
                    <td style="padding: 4px; width: 20%; font-weight: bold; color: #555;">Room</td>
                    <td style="padding: 4px; color: #111;">' . htmlspecialchars($room) . '</td>
                </tr>
            </table>
        </div>

        <!-- Payment Breakdown -->
        <div style="border: 1px solid #ccc; padding: 10px; background-color: #f9f9f9;">
            <h4 style="margin: 0 0 8px; font-size: 13px; text-transform: uppercase; color: #374151;">Payment Breakdown</h4>
            <table style="width: 100%; border-collapse: collapse; font-size: 12px;">
                <tr style="border-bottom: 1px solid #e5e7eb;">
                    <td style="padding: 6px; width: 60%; color: #374151;">Rent Amount</td>
                    <td style="padding: 6px; text-align: right; color: #111;">₹' . number_format($displayRent, 2) . '</td>
                </tr>
                ' . ($displayCaution > 0 ? '
                <tr style="border-bottom: 1px solid #e5e7eb;">
                    <td style="padding: 6px; color: #374151;">Caution Deposit (One-time)</td>
                    <td style="padding: 6px; text-align: right; color: #111;">₹' . number_format($displayCaution, 2) . '</td>
                </tr>' : '') . '
                ' . ($displayAdmission > 0 ? '
                <tr style="border-bottom: 1px solid #e5e7eb;">
                    <td style="padding: 6px; color: #374151;">Admission Fee (One-time)</td>
                    <td style="padding: 6px; text-align: right; color: #111;">₹' . number_format($displayAdmission, 2) . '</td>
                </tr>' : '') . '
                <tr style="border-top: 2px solid #cbd5e1; background-color: #f1f5f9;">
                    <td style="padding: 7px 6px; font-weight: bold; color: #0f172a;">Total Billed</td>
                    <td style="padding: 7px 6px; text-align: right; font-weight: bold; color: #0f172a;">₹' . number_format($invoiceTotal, 2) . '</td>
                </tr>
                <tr style="border-bottom: 1px solid #e5e7eb;">
                    <td style="padding: 6px; font-weight: bold; color: #2e7d32;">Amount Paid</td>
                    <td style="padding: 6px; text-align: right; font-weight: bold; color: #2e7d32;">₹' . number_format($paidAmount, 2) . '</td>
                </tr>
                ' . ($balanceAmount > 0 ? '
                <tr style="border-bottom: 1px solid #e5e7eb; background-color: #fef2f2;">
                    <td style="padding: 6px; font-weight: bold; color: #dc2626;">Balance Remaining</td>
                    <td style="padding: 6px; text-align: right; font-weight: bold; color: #dc2626;">₹' . number_format($balanceAmount, 2) . '</td>
                </tr>' : '') . '
                ' . ($advanceAmount > 0 ? '
                <tr style="border-bottom: 1px solid #e5e7eb; background-color: #eff6ff;">
                    <td style="padding: 6px; font-weight: bold; color: #2563eb;">Advance Carried Forward</td>
                    <td style="padding: 6px; text-align: right; font-weight: bold; color: #2563eb;">₹' . number_format($advanceAmount, 2) . '</td>
                </tr>' : '') . '
                <tr style="border-top: 1px solid #94a3b8;">
                    <td style="padding: 8px 6px; font-weight: bold; font-size: 13px;">Payment Status</td>
                    <td style="padding: 8px 6px; text-align: right; font-weight: bold; font-size: 13px; color: ' . $statusColor . ';">' . $statusText . '</td>
                </tr>
            </table>
        </div>

        <!-- Footer -->
        <div style="text-align: center; font-size: 11px; color: #64748b; margin-top: 25px;">
            <p style="margin: 3px 0;">Thank you for staying with us at Saiyoojyam.</p>
            <p style="margin: 3px 0;">For queries, contact the hostel office.</p>
        </div>

    </div> <!-- End border wrapper -->

    </body>
    </html>';

        $mpdf->WriteHTML($html);

        return $this->response
            ->setContentType('application/pdf')
            ->setBody($mpdf->Output('invoice_' . ($invoiceNo ? 'INV' . $invoiceNo : ($inmateUid ?: $id)) . '.pdf', 'I'));
    }


    public function Delete($id = null){
        if(empty($id)){
            return redirect()->to(site_url().'Admin/Inmates');
        }

        $inmate = $this->common_model->SingleRow('saiyoojyam_inmates',array('inmates_id' => $id));

        if(empty($inmate)){

            $flashdata = array(
                'type' => 'error',
                'msg'  => 'Inmate not found',
            );

            $this->session->setFlashdata('alert',$flashdata);

            return redirect()->to(site_url().'Admin/Inmates');
        }

        $invoice = $this->common_model->SingleRow('saiyoojyam_invoice',array('invoice_inmates' => $id));

        if(!empty($invoice)){

            $flashdata = array(
                'type' => 'error',
                'msg'  => 'Cannot delete: Inmate has payment/invoice history',
            );

            $this->session->setFlashdata('alert',$flashdata);

            return redirect()->to(site_url().'Admin/Inmates');
        }

        $this->common_model->DeleteData('saiyoojyam_inmates',array('inmates_id' => $id));

        $this->common_model->DeleteData('saiyoojyam_inmate_room_history',array('room_history_inmates_id' => $id));

        if (!empty($inmate->inmates_user_id)) {
            $db = \Config\Database::connect();
            $db->table('auth_identities')->where('user_id', $inmate->inmates_user_id)->delete();
            $db->table('auth_groups_users')->where('user_id', $inmate->inmates_user_id)->delete();
            $db->table('users')->where('id', $inmate->inmates_user_id)->delete();
            if ($db->tableExists('saiyoojyam_users')) {
                $db->table('saiyoojyam_users')->where('users_id', $inmate->inmates_user_id)->delete();
            }
        }

        $uploadPath = WRITEPATH . 'uploads/inmates/';

        if(!empty($inmate->inmates_id_proof) && is_file($uploadPath.$inmate->inmates_id_proof)){
            @unlink($uploadPath.$inmate->inmates_id_proof);
        }

        if(!empty($inmate->inmates_photo) && is_file($uploadPath.$inmate->inmates_photo)){
            @unlink($uploadPath.$inmate->inmates_photo);
        }

        $flashdata = array(
            'type' => 'success',
            'msg'  => 'Inmate Deleted Successfully',
        );

        $this->session->setFlashdata('alert',$flashdata);

        return redirect()->to(site_url().'Admin/Inmates');
    }


    public function CheckOut($id = null){

        $isAjax = $this->request->isAJAX() || $this->request->getPost("is_ajax") || ($this->request->getHeaderLine("X-Requested-With") === "XMLHttpRequest");

        $inmateId = $id ?: $this->request->getPost('inmates_id');
        $inmate = $this->common_model->SingleRow('saiyoojyam_inmates', array('inmates_id' => $inmateId));

        if(empty($inmate)){
            $msg = 'Inmate not found.';
            if ($isAjax) {
                return $this->response->setStatusCode(404)->setJSON(['status' => false, 'message' => $msg]);
            }
            $this->session->setFlashdata('alert', ['type' => 'error', 'msg' => $msg]);
            return redirect()->to(site_url().'Admin/Inmates');
        }

        $today = date('Y-m-d');

        // Check if inmate is already completely checked out in the past or today
        if($inmate->inmates_status === 'checked_out' && !empty($inmate->inmates_check_out_date) && $inmate->inmates_check_out_date <= $today){
            $msg = 'Inmate has already checked out on ' . date('d-M-Y', strtotime($inmate->inmates_check_out_date)) . '.';
            if ($isAjax) {
                return $this->response->setStatusCode(400)->setJSON(['status' => false, 'message' => $msg]);
            }
            $this->session->setFlashdata('alert', ['type' => 'error', 'msg' => $msg]);
            return redirect()->to(site_url().'Admin/Inmates');
        }

        $checkout_type = $this->request->getPost('checkout_type') ?: 'today';

        if ($checkout_type === 'upcoming') {
            $checkout_date = trim((string)$this->request->getPost('upcoming_checkout_date'));
            if (empty($checkout_date)) {
                $checkout_date = trim((string)$this->request->getPost('checkout_date'));
            }
            if (empty($checkout_date)) {
                $msg = 'Please select a valid upcoming check out date.';
                if ($isAjax) {
                    return $this->response->setStatusCode(400)->setJSON(['status' => false, 'message' => $msg]);
                }
                $this->session->setFlashdata('alert', ['type' => 'error', 'msg' => $msg]);
                return redirect()->to(site_url().'Admin/Inmates');
            }
            if ($checkout_date < $today) {
                $msg = 'Upcoming check out date must be today or a future date.';
                if ($isAjax) {
                    return $this->response->setStatusCode(400)->setJSON(['status' => false, 'message' => $msg]);
                }
                $this->session->setFlashdata('alert', ['type' => 'error', 'msg' => $msg]);
                return redirect()->to(site_url().'Admin/Inmates');
            }
        } else {
            $checkout_date = $today;
        }

        $isShortTerm = ((int)($inmate->inmates_duration_of_stay ?? 0) === 1);

        // For Long Term inmates only:
        // If resident already has a scheduled upcoming check-out date in the future,
        // rescheduled check-out date cannot be earlier than the currently scheduled date.
        $existingCheckout = (!empty($inmate->inmates_check_out_date) && $inmate->inmates_check_out_date !== '0000-00-00') ? $inmate->inmates_check_out_date : null;
        if (!$isShortTerm && $existingCheckout && $existingCheckout > $today && $checkout_date < $existingCheckout) {
            $existing_fmt = date('d-M-Y', strtotime($existingCheckout));
            $msg = 'Check out date cannot be earlier than currently scheduled date (' . $existing_fmt . ').';
            if ($isAjax) {
                return $this->response->setStatusCode(400)->setJSON(['status' => false, 'message' => $msg]);
            }
            $this->session->setFlashdata('alert', ['type' => 'error', 'msg' => $msg]);
            return redirect()->to(site_url().'Admin/Inmates');
        }

        $overrideLock = ($this->request->getPost('override_lock') == '1');

        // Validate 1-month minimum stay rule: Inmates can check out only after 1 month from check in date
        // Note: Policy applies ONLY to Long Term stay. Short Term stays (duration_of_stay == 1) do NOT require a 1-month minimum stay!
        if (!$overrideLock && !$isShortTerm && !empty($inmate->inmates_check_in_date) && $inmate->inmates_check_in_date !== '0000-00-00') {
            $one_month = date('Y-m-d', strtotime($inmate->inmates_check_in_date . ' + 1 month'));
            if ($checkout_date < $one_month) {
                $checkin_fmt = date('d-M-Y', strtotime($inmate->inmates_check_in_date));
                $eligible_fmt = date('d-M-Y', strtotime($one_month));
                $msg = 'Check out is allowed only after one month from the check in date (' . $checkin_fmt . '). Earliest allowed check out date is ' . $eligible_fmt . '.';
                if ($isAjax) {
                    return $this->response->setStatusCode(400)->setJSON(['status' => false, 'message' => $msg]);
                }
                $this->session->setFlashdata('alert', ['type' => 'error', 'msg' => $msg]);
                return redirect()->to(site_url().'Admin/Inmates');
            }
        }

        if (!empty($inmate->inmates_check_in_date) && $checkout_date < $inmate->inmates_check_in_date) {
            $msg = 'Check out date cannot be earlier than check in date (' . date('d-M-Y', strtotime($inmate->inmates_check_in_date)) . ').';
            if ($isAjax) {
                return $this->response->setStatusCode(400)->setJSON(['status' => false, 'message' => $msg]);
            }
            $this->session->setFlashdata('alert', ['type' => 'error', 'msg' => $msg]);
            return redirect()->to(site_url().'Admin/Inmates');
        }

        // Determine status:
        // If checkout is today or past, status is 'checked_out'
        // If checkout is an upcoming date in future, inmate remains 'active' until that date arrives
        $status = ($checkout_date <= $today) ? 'checked_out' : 'active';

        $this->common_model->EditData(array(
            'inmates_check_out_date' => $checkout_date,
            'inmates_status'         => $status,
        ), array('inmates_id' => $inmateId), 'saiyoojyam_inmates');

        // Recalculate rent and synchronize invoice balance if checkout date changed
        $this->syncCheckoutExtensionRent($inmateId, $existingCheckout, $checkout_date);

        $formatted_date = date('d-M-Y', strtotime($checkout_date));
        $msg = ($status === 'checked_out')
            ? "Inmate checked out successfully today ($formatted_date)."
            : "Upcoming check out date scheduled successfully for $formatted_date. Resident remains active until this date.";

        if ($isAjax) {
            return $this->response->setJSON([
                'status'        => true,
                'message'       => $msg,
                'checkout_date' => $formatted_date,
                'inmate_status' => $status
            ]);
        }

        $this->session->setFlashdata('alert', ['type' => 'success', 'msg' => $msg]);
        return redirect()->to(site_url().'Admin/Inmates');
    }

    /**
     * Synchronize invoice rent and balance when an inmate's checkout date is updated/extended.
     */
    public function syncCheckoutExtensionRent($inmateId, $oldCheckout = null, $newCheckout = null)
    {
        $inmate = $this->common_model->SingleRow('saiyoojyam_inmates', ['inmates_id' => $inmateId]);
        if (!$inmate) {
            return;
        }

        $checkIn = $inmate->inmates_check_in_date;
        $checkOut = !empty($newCheckout) ? $newCheckout : $inmate->inmates_check_out_date;

        if (empty($checkIn) || $checkIn === '0000-00-00' || empty($checkOut) || $checkOut === '0000-00-00') {
            return;
        }

        $checkoutMonth = date('Y-m-01', strtotime($checkOut));
        $checkinMonth = date('Y-m-01', strtotime($checkIn));

        // Find existing invoice for checkout month, or check-in month
        $invoice = $this->common_model->SingleRow('saiyoojyam_invoice', [
            'invoice_inmates'       => $inmateId,
            'invoice_payment_month' => $checkoutMonth,
        ]);

        if (!$invoice) {
            $invoice = $this->common_model->SingleRow('saiyoojyam_invoice', [
                'invoice_inmates'       => $inmateId,
                'invoice_payment_month' => $checkinMonth,
            ]);
        }

        if (!$invoice) {
            return;
        }

        $isShortTerm = ((int)$inmate->inmates_duration_of_stay === 1);

        $effective_tariff = $this->getEffectiveTariff($inmateId, $invoice->invoice_payment_month);
        $monthlyBaseRent = !empty($effective_tariff) ? (float)$this->getApplicableRent($effective_tariff->tariffs_id, $invoice->invoice_payment_month, $effective_tariff->tariffs_price) : 0;
        if ($monthlyBaseRent <= 0 && !empty($inmate->inmates_tariffs)) {
            $tariff = $this->common_model->SingleRow('saiyoojyam_tariffs', ['tariffs_id' => $inmate->inmates_tariffs]);
            $monthlyBaseRent = !empty($tariff) ? (float)$tariff->tariffs_price : 0;
        }

        if ($monthlyBaseRent <= 0) {
            return;
        }

        $invMonth = $invoice->invoice_payment_month;
        $invYear = (int)date('Y', strtotime($invMonth));
        $invMonthNum = (int)date('m', strtotime($invMonth));
        $daysInInvMonth = cal_days_in_month(CAL_GREGORIAN, $invMonthNum, $invYear);
        $perDayRate = $monthlyBaseRent / $daysInInvMonth;

        if ($isShortTerm) {
            $dIn = new \DateTime($checkIn);
            $dOut = new \DateTime($checkOut);

            if (date('Y-m', strtotime($checkOut)) === date('Y-m', strtotime($invMonth))) {
                if (date('Y-m', strtotime($checkIn)) === date('Y-m', strtotime($invMonth))) {
                    $diff = $dIn->diff($dOut);
                    $stayDays = max(1, (int)$diff->days);
                } else {
                    $stayDays = max(1, (int)date('j', strtotime($checkOut)));
                }
            } else {
                $inDay = (int)date('j', strtotime($checkIn));
                $stayDays = max(1, $daysInInvMonth - $inDay + 1);
            }

            $expectedRent = round($stayDays * $perDayRate, 2);
        } else {
            $expectedRent = $this->getVacatingRent($monthlyBaseRent, $invMonth, $checkOut, $checkIn);
        }

        $currentRent = (float)$invoice->invoice_rent;
        if (abs($expectedRent - $currentRent) > 0.01) {
            $rentDiff = $expectedRent - $currentRent;
            $newTotal = round((float)$invoice->invoice_total + $rentDiff, 2);
            $paidAmount = (float)$invoice->invoice_paid_amount;
            $newBalance = max(0, round($newTotal - $paidAmount, 2));
            $newAdvance = max(0, round($paidAmount - $newTotal, 2));

            $newStatus = 1; // Fully paid
            if ($newBalance > 0.01) {
                $newStatus = 2; // Partially paid
            } elseif ($newAdvance > 0.01) {
                $newStatus = 3; // Advance paid
            }

            $this->common_model->EditData([
                'invoice_rent'    => $expectedRent,
                'invoice_total'   => $newTotal,
                'invoice_balance' => $newBalance,
                'invoice_advance' => $newAdvance,
                'invoice_status'  => $newStatus,
            ], ['invoice_id' => $invoice->invoice_id], 'saiyoojyam_invoice');
        }
    }

    /**
     * Helper to synchronize current invoice of an inmate with their current check out date.
     */
    public function syncInmateCurrentInvoiceWithCheckout($inmateId)
    {
        $inmate = $this->common_model->SingleRow('saiyoojyam_inmates', ['inmates_id' => $inmateId]);
        if ($inmate && !empty($inmate->inmates_check_out_date) && $inmate->inmates_check_out_date !== '0000-00-00') {
            $this->syncCheckoutExtensionRent($inmateId, null, $inmate->inmates_check_out_date);
        }
    }


    private function getApplicableRent($tariff_id, $payment_month, $current_price){

        $history = $this->common_model->FetchWhereOrderby('saiyoojyam_tariff_history',array('tariff_history_tariff_id' => $tariff_id),'tariff_history_effective_month','ASC');

        $pm = date('Y-m', strtotime($payment_month));

        if(empty($history)){

            return $current_price;
        }

        $applicable = $history[0]->tariff_history_old_price;

        foreach($history as $h){

            if($h->tariff_history_effective_month <= $pm){

                $applicable = $h->tariff_history_new_price;
            }
        }

        return $applicable;
    }


    private function getEffectiveRoomId($inmate_id, $payment_month){

        $room_history = $this->common_model->FetchWhereOrderby('saiyoojyam_inmate_room_history',array('room_history_inmates_id' => $inmate_id),'room_history_effective_month','ASC');

        $pm = date('Y-m', strtotime($payment_month));

        $inmate = $this->common_model->SingleRow('saiyoojyam_inmates',array('inmates_id' => $inmate_id));

        if(empty($room_history)){

            return $inmate->inmates_rooms;
        }

        $effective_room = null;

        foreach($room_history as $h){

            if($h->room_history_effective_month <= $pm){

                $effective_room = $h->room_history_new_room;
            }
        }

        if($effective_room === null){

            $effective_room = $room_history[0]->room_history_old_room;
        }

        return $effective_room;
    }


    private function findTariffForRoom($room_id, $building_id = null, $room_type_id = null){
        $db = \Config\Database::connect('default');

        if (!empty($building_id) && !empty($room_type_id)) {
            $t = $db->table('saiyoojyam_tariffs')
                ->where('tariffs_building', (int)$building_id)
                ->where('tariffs_room_types', (int)$room_type_id)
                ->get()
                ->getRow();
            if ($t) return $t;
        }

        if (!empty($building_id) && !empty($room_id)) {
            $room = $db->table('saiyoojyam_rooms')->where('rooms_id', (int)$room_id)->get()->getRow();
            if ($room && !empty($room->rooms_type)) {
                $t = $db->table('saiyoojyam_tariffs')
                    ->where('tariffs_building', (int)$building_id)
                    ->where('tariffs_room_types', (int)$room->rooms_type)
                    ->get()
                    ->getRow();
                if ($t) return $t;
            }
        }

        if (!empty($room_id)) {
            $t = $db->table('saiyoojyam_tariffs')
                ->where('tariffs_rooms', (string)$room_id)
                ->get()
                ->getRow();
            if ($t) return $t;

            $t = $db->table('saiyoojyam_tariffs')
                ->where("FIND_IN_SET(" . $db->escape((string)$room_id) . ", tariffs_rooms) > 0")
                ->get()
                ->getRow();
            if ($t) return $t;
        }

        return null;
    }

    private function getEffectiveTariff($inmate_id, $payment_month){

        $room_id = $this->getEffectiveRoomId($inmate_id, $payment_month);

        $room = $this->common_model->SingleRow('saiyoojyam_rooms',array('rooms_id' => $room_id));

        if(empty($room)){

            return null;
        }

        return $this->findTariffForRoom($room->rooms_id, $room->rooms_building, $room->rooms_type ?? null);
    }

    private function getSplitMonthRent($inmate_id, $payment_month, $default_monthly_rent){

        $room_history = $this->common_model->FetchWhereOrderby('saiyoojyam_inmate_room_history', array('room_history_inmates_id' => $inmate_id), 'room_history_effective_date', 'ASC');

        if(empty($room_history)){

            return $default_monthly_rent;
        }

        $pm = date('Y-m', strtotime($payment_month));

        $year = (int) date('Y', strtotime($pm));

        $month = (int) date('n', strtotime($pm));

        $days_in_month = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        $changes_in_month = array();

        $current_room = null;

        $inmate = $this->common_model->SingleRow('saiyoojyam_inmates', array('inmates_id' => $inmate_id));

        $first_day = $pm . '-01';

        foreach($room_history as $h){

            $ed = $h->room_history_effective_date;

            if(empty($ed) || $ed == '0000-00-00'){

                continue;
            }

            if(date('Y-m', strtotime($ed)) == $pm){

                $changes_in_month[] = $h;

            }elseif($ed < $first_day){

                $current_room = $h->room_history_new_room;
            }
        }

        if(empty($changes_in_month)){

            return $default_monthly_rent;
        }

        if($current_room === null){

            $current_room = !empty($changes_in_month[0]) ? $changes_in_month[0]->room_history_old_room : (!empty($inmate) ? $inmate->inmates_rooms : $room_history[0]->room_history_old_room);
        }

        $room_per_day = array();

        for($d = 1; $d <= $days_in_month; $d++){

            $room_per_day[$d] = $current_room;
        }

        foreach($changes_in_month as $h){

            $change_day = (int) date('j', strtotime($h->room_history_effective_date));

            for($d = $change_day; $d <= $days_in_month; $d++){

                $room_per_day[$d] = $h->room_history_new_room;
            }
        }

        $room_prices = array();

        foreach($room_per_day as $room_id){

            if(isset($room_prices[$room_id])){

                continue;
            }

            $room = $this->common_model->SingleRow('saiyoojyam_rooms', array('rooms_id' => $room_id));

            $tariff = !empty($room) ? $this->findTariffForRoom($room->rooms_id, $room->rooms_building, $room->rooms_type ?? null) : null;

            $stored_price = 0;

            foreach($room_history as $h){

                if($h->room_history_old_room == $room_id){

                    $stored_price = $h->room_history_old_tariff_price;
                }

                if($h->room_history_new_room == $room_id){

                    $stored_price = $h->room_history_new_tariff_price;
                }
            }

            $room_prices[$room_id] = !empty($tariff) ? $this->getApplicableRent($tariff->tariffs_id, $pm, $tariff->tariffs_price) : $stored_price;
        }

        $per_day = array();

        foreach($room_prices as $room_id => $monthly_price){

            $per_day[$room_id] = $monthly_price / $days_in_month;
        }

        $split_rent = 0;

        foreach($room_per_day as $room_id){

            $split_rent += $per_day[$room_id];
        }

        return round($split_rent, 2);
    }

    private function getVacatingRent($monthly_rent, $payment_month, $check_out_date, $check_in_date = null){

        if(empty($check_out_date) || $check_out_date == '0000-00-00'){

            return $monthly_rent;
        }

        $pm = date('Y-m', strtotime($payment_month));

        $cm = date('Y-m', strtotime($check_out_date));

        if($pm != $cm){

            return $monthly_rent;
        }

        $day = (int) date('j', strtotime($check_out_date));
        $year = (int) date('Y', strtotime($check_out_date));
        $month = (int) date('n', strtotime($check_out_date));
        $days_in_month = cal_days_in_month(CAL_GREGORIAN, $month, $year);

        $per_day = $monthly_rent / $days_in_month;

        // If the inmate joined in the same month as vacating, charge from check-in to check-out
        if (!empty($check_in_date) && $check_in_date != '0000-00-00' && date('Y-m', strtotime($check_in_date)) == $cm) {
            $in_day = (int) date('j', strtotime($check_in_date));
            $stay_days = max(1, $day - $in_day + 1);
        } else {
            // Vacating month (joined in an earlier month): charge for days from 1st to checkout day
            $stay_days = $day;
        }

        if ($stay_days > $days_in_month) {
            $stay_days = $days_in_month;
        }

        $monthly_rent = round($stay_days * $per_day, 2);

        return $monthly_rent;
    }



    public function Pending()
    {
        return redirect()->to(base_url("Admin/Home#pending-bookings-section"));
    }

    public function ApproveBooking()
    {
        $isAjax = $this->request->isAJAX() || $this->request->getPost("is_ajax") || ($this->request->getHeaderLine("X-Requested-With") === "XMLHttpRequest");

        $inmateId = (int) $this->request->getPost("inmates_id");
        $username = trim((string) $this->request->getPost("username"));
        $email    = trim((string) $this->request->getPost("email"));
        $phone    = trim((string) $this->request->getPost("phone"));
        $password = trim((string) $this->request->getPost("password"));

        if ($inmateId <= 0) {
            $msg = "Invalid booking ID.";
            if ($isAjax) {
                return $this->response->setStatusCode(400)->setJSON(["status" => false, "message" => $msg]);
            }
            return redirect()->back()->with("error", $msg);
        }

        if (empty($username) || empty($email)) {
            $msg = "Username and Email are required to approve inmate and create their login.";
            if ($isAjax) {
                return $this->response->setStatusCode(400)->setJSON(["status" => false, "message" => $msg]);
            }
            return redirect()->back()->with("error", $msg);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $msg = "Please provide a valid email address for the inmate.";
            if ($isAjax) {
                return $this->response->setStatusCode(400)->setJSON(["status" => false, "message" => $msg]);
            }
            return redirect()->back()->with("error", $msg);
        }

        $db = \Config\Database::connect();
        $inmate = $db->table("saiyoojyam_inmates")->where("inmates_id", $inmateId)->get()->getRow();
        if (!$inmate) {
            $msg = "Inmate booking record not found.";
            if ($isAjax) {
                return $this->response->setStatusCode(404)->setJSON(["status" => false, "message" => $msg]);
            }
            return redirect()->back()->with("error", $msg);
        }

        // 1. Resolve or Create CodeIgniter Shield User
        // Guard against duplicate email belonging to another active or pending resident
        $otherInmateByEmail = $db->table("saiyoojyam_inmates")
            ->where("inmates_id !=", $inmateId)
            ->where("LOWER(inmates_email)", strtolower($email))
            ->whereIn("inmates_status", ["active", "pending"])
            ->get()
            ->getRow();

        if ($otherInmateByEmail) {
            $msg = "The email '{$email}' is already registered to another resident ({$otherInmateByEmail->inmates_name}, UID: {$otherInmateByEmail->inmates_uid}). Each resident must have their own unique email address.";
            if ($isAjax) {
                return $this->response->setStatusCode(400)->setJSON(["status" => false, "message" => $msg]);
            }
            return redirect()->back()->with("error", $msg);
        }

        $existingEmailIdentity = $db->table("auth_identities")
            ->where("type", "email_password")
            ->where("LOWER(secret)", strtolower($email))
            ->get()
            ->getRow();

        $existingUserByUsername = $db->table("users")
            ->where("LOWER(username)", strtolower($username))
            ->get()
            ->getRow();

        $userId = 0;
        $now = date("Y-m-d H:i:s");

        if ($existingEmailIdentity) {
            // Check if this identity belongs to a DIFFERENT inmate
            $otherInmateByUser = $db->table("saiyoojyam_inmates")
                ->where("inmates_id !=", $inmateId)
                ->where("inmates_user_id", (int) $existingEmailIdentity->user_id)
                ->whereIn("inmates_status", ["active", "pending"])
                ->get()
                ->getRow();

            if ($otherInmateByUser) {
                $msg = "The email '{$email}' is already in use by another resident account ({$otherInmateByUser->inmates_name}, UID: {$otherInmateByUser->inmates_uid}). Please enter a unique email address.";
                if ($isAjax) {
                    return $this->response->setStatusCode(400)->setJSON(["status" => false, "message" => $msg]);
                }
                return redirect()->back()->with("error", $msg);
            }

            // An account already exists for this email address -> re-use and activate
            $existingUser = $db->table("users")->where("id", $existingEmailIdentity->user_id)->get()->getRow();

            if ($existingUser) {
                $userId = (int) $existingUser->id;

                // Update username if requested and not taken by someone else
                if (strtolower($existingUser->username) !== strtolower($username)) {
                    if (!$existingUserByUsername || $existingUserByUsername->id == $userId) {
                        $db->table("users")->where("id", $userId)->update([
                            "username"   => $username,
                            "active"     => 1,
                            "updated_at" => $now,
                        ]);
                    } else {
                        // Username is taken by another account, keep existing username
                        $username = $existingUser->username;
                        $db->table("users")->where("id", $userId)->update([
                            "active"     => 1,
                            "updated_at" => $now,
                        ]);
                    }
                } else {
                    $db->table("users")->where("id", $userId)->update([
                        "active"     => 1,
                        "updated_at" => $now,
                    ]);
                }

                // Update password only if explicitly provided; otherwise keep existing or wait for set-password link
                $identUpdate = ["updated_at" => $now];
                if (!empty($password)) {
                    $identUpdate["secret2"] = password_hash($password, PASSWORD_DEFAULT);
                    $identUpdate["force_reset"] = 0;
                }
                $db->table("auth_identities")->where("id", $existingEmailIdentity->id)->update($identUpdate);
            } else {
                // Clean up orphaned identity if parent user row was missing
                $db->table("auth_identities")->where("id", $existingEmailIdentity->id)->delete();
                $existingEmailIdentity = null;
            }
        }

        if (!$userId) {
            // Create brand new Shield user
            if ($existingUserByUsername) {
                // If username is taken, append unique suffix
                $username = $username . '_' . strtolower($inmate->inmates_uid ?: rand(100, 999));
            }

            $db->table("users")->insert([
                "username"   => $username,
                "active"     => 1,
                "created_at" => $now,
                "updated_at" => $now,
            ]);
            $userId = (int) $db->insertID();

            // Insert identity with unusable placeholder hash until resident sets password via email link
            $initialSecret = !empty($password) ? $password : bin2hex(random_bytes(24));
            $db->table("auth_identities")->insert([
                "user_id"     => $userId,
                "type"        => "email_password",
                "name"        => "",
                "secret"      => $email,
                "secret2"     => password_hash($initialSecret, PASSWORD_DEFAULT),
                "force_reset" => empty($password) ? 1 : 0,
                "created_at"  => $now,
                "updated_at"  => $now,
            ]);

            // Add group
            $db->table("auth_groups_users")->insert([
                "user_id"    => $userId,
                "group"      => "user",
                "created_at" => $now,
            ]);
        }

        // 2. Sync saiyoojyam_users
        if ($db->tableExists("saiyoojyam_users")) {
            $sUser = $db->table("saiyoojyam_users")->where("users_id", $userId)->get()->getRow();
            if ($sUser) {
                $db->table("saiyoojyam_users")->where("users_id", $userId)->update([
                    "users_name"   => $inmate->inmates_name,
                    "users_email"  => $email,
                    "users_mobile" => $phone ?: $inmate->inmates_phone_no,
                ]);
            } else {
                $db->table("saiyoojyam_users")->insert([
                    "users_id"         => $userId,
                    "users_name"       => $inmate->inmates_name,
                    "users_email"      => $email,
                    "users_mobile"     => $phone ?: $inmate->inmates_phone_no,
                    "users_address"    => "",
                    "users_created_at" => $now,
                ]);
            }
        }

        // 3. Sync saiyoojyam_customers
        if ($db->tableExists("saiyoojyam_customers")) {
            $cust = $db->table("saiyoojyam_customers")->where("customer_email", $email)->get()->getRow();
            if ($cust) {
                $db->table("saiyoojyam_customers")->where("customer_id", $cust->customer_id)->update([
                    "customer_name"  => $inmate->inmates_name,
                    "customer_phone" => $phone ?: $inmate->inmates_phone_no,
                    "updated_at"     => $now,
                ]);
            } else {
                $db->table("saiyoojyam_customers")->insert([
                    "customer_name"  => $inmate->inmates_name,
                    "customer_email" => $email,
                    "customer_phone" => $phone ?: $inmate->inmates_phone_no,
                    "created_at"     => $now,
                    "updated_at"     => $now,
                ]);
            }
        }

        // 4. Update saiyoojyam_inmates status to "active"
        $updateInmate = [
            "inmates_status"      => "active",
            "inmates_user_id"     => $userId,
            "inmates_email"       => $email,
            "inmates_approved_at" => $now,
        ];
        if (!empty($phone)) {
            $updateInmate["inmates_phone_no"] = $phone;
        }

        $postedCheckOut = $this->request->getPost("check_out_date");
        if (!empty($postedCheckOut) && $postedCheckOut !== '0000-00-00') {
            $updateInmate["inmates_check_out_date"] = date('Y-m-d', strtotime($postedCheckOut));
        }

        $db->table("saiyoojyam_inmates")->where("inmates_id", $inmateId)->update($updateInmate);

        // 5. Send Approval Email to User with Credentials
        $buildingRow = $db->table("saiyoojyam_building")->where("building_id", (int) $inmate->inmates_building)->get()->getRow();
        $roomRow = $db->table("saiyoojyam_rooms")->where("rooms_id", (int) $inmate->inmates_rooms)->get()->getRow();
        $buildingName = $buildingRow ? $buildingRow->building_name : "Saiyoojyam Hostel";
        $roomName = $roomRow ? "Room " . $roomRow->rooms_name : "Room #" . $inmate->inmates_rooms;

        $finalCheckOut = !empty($postedCheckOut) && $postedCheckOut !== '0000-00-00'
            ? date('Y-m-d', strtotime($postedCheckOut))
            : (!empty($inmate->inmates_check_out_date) && $inmate->inmates_check_out_date !== '0000-00-00' ? $inmate->inmates_check_out_date : null);
        $isShortTermBooking = ((int) $inmate->inmates_duration_of_stay === 1);
        $checkOutRow = '';
        if ($isShortTermBooking && !empty($finalCheckOut)) {
            $checkOutRow = '<tr>
                        <td class="details-label">Check-out Date:</td>
                        <td class="details-value">' . date("d M Y", strtotime($finalCheckOut)) . '</td>
                    </tr>';
        }

        $emailSent = false;
        $emailError = null;
        if (!empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                // Ensure OTP/Set-Password token table exists and generate a 48-hour one-time setup token
                if (!$db->tableExists("saiyoojyam_otp_password_resets")) {
                    $forge = \Config\Database::forge();
                    $forge->addField([
                        "id"         => ["type" => "INT", "constraint" => 11, "unsigned" => true, "auto_increment" => true],
                        "email"      => ["type" => "VARCHAR", "constraint" => "255", "null" => false],
                        "token_hash" => ["type" => "VARCHAR", "constraint" => "64", "null" => false],
                        "expires_at" => ["type" => "DATETIME", "null" => false],
                        "created_at" => ["type" => "DATETIME", "null" => false],
                        "is_used"    => ["type" => "TINYINT", "constraint" => 1, "default" => 0],
                    ]);
                    $forge->addKey("id", true);
                    $forge->createTable("saiyoojyam_otp_password_resets", true);
                }

                $normalizedEmail = strtolower($email);
                $db->table("saiyoojyam_otp_password_resets")
                    ->where("email", $normalizedEmail)
                    ->where("is_used", 0)
                    ->update(["is_used" => 1]);

                $resetToken = bin2hex(random_bytes(32));
                $db->table("saiyoojyam_otp_password_resets")->insert([
                    "email"      => $normalizedEmail,
                    "token_hash" => hash("sha256", $resetToken),
                    "expires_at" => date("Y-m-d H:i:s", time() + 172800), // 48 hours
                    "created_at" => $now,
                    "is_used"    => 0,
                ]);

                $host = strtolower((string) ($_SERVER["HTTP_HOST"] ?? ""));
                $isLocal = $host === "" || str_contains($host, "localhost") || str_contains($host, "127.0.0.1");
                $defaultPortalUrl = $isLocal ? "http://localhost:3000" : "https://saiyoojyam.com";
                $portalUrl = rtrim((string) env("FRONTEND_URL", $defaultPortalUrl), "/");
                $setPasswordUrl = $portalUrl . "/?reset_token=" . urlencode($resetToken) . "&email=" . urlencode($normalizedEmail);

                $emailService = $this->initBookingEmailService();
                $emailService->setTo($email);
                $emailService->setSubject("Booking Approved - Set Your Saiyoojyam Login Password");

                $htmlMessage = '<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background-color: #f7f7f9; margin: 0; padding: 24px; color: #1f2937; }
        .container { max-width: 580px; margin: 0 auto; background: #ffffff; border-radius: 16px; overflow: hidden; box-shadow: 0 6px 24px rgba(0,0,0,0.07); border: 1px solid #eaeaea; }
        .header { background: linear-gradient(135deg, #FF561C 0%, #e0450d 100%); padding: 32px 24px; text-align: center; color: #ffffff; }
        .header h1 { margin: 0 0 8px 0; font-size: 24px; font-weight: 700; }
        .header p { margin: 0; font-size: 14px; opacity: 0.95; }
        .content { padding: 32px 28px; }
        .greeting { font-size: 16px; font-weight: 700; margin-bottom: 12px; color: #111827; }
        .intro { font-size: 14px; line-height: 1.6; color: #4b5563; margin-bottom: 22px; }
        .details-card { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 12px; padding: 18px; margin-bottom: 22px; }
        .details-title { font-size: 12px; font-weight: 700; text-transform: uppercase; color: #6b7280; margin-bottom: 10px; letter-spacing: 0.5px; }
        .details-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .details-table td { padding: 6px 0; }
        .details-label { color: #6b7280; }
        .details-value { font-weight: 600; color: #111827; text-align: right; }
        .cred-box { background: #fff5f2; border: 2px dashed #FF561C; border-radius: 12px; padding: 20px; margin: 24px 0; }
        .cred-title { font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #c23807; margin-bottom: 14px; }
        .cred-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .cred-table td { padding: 8px 0; }
        .btn-wrapper { text-align: center; margin: 24px 0 12px 0; }
        .btn { display: inline-block; background: #FF561C; color: #ffffff !important; font-weight: 700; font-size: 14px; padding: 13px 32px; border-radius: 8px; text-decoration: none; box-shadow: 0 4px 14px rgba(255,86,28,0.3); }
        .footer { background: #f9fafb; padding: 20px 24px; text-align: center; font-size: 12px; color: #6b7280; border-top: 1px solid #e5e7eb; line-height: 1.5; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Booking Approved!</h1>
            <p>Welcome to Saiyoojyam Ladies Hostels</p>
        </div>
        <div class="content">
            <div class="greeting">Dear ' . esc($inmate->inmates_name) . ',</div>
            <div class="intro">
                We are pleased to inform you that your online room reservation has been officially <strong>approved</strong> by the hostel administration! Your inmate account is now active.
            </div>

            <!-- Booking Summary -->
            <div class="details-card">
                <div class="details-title">Booking Details</div>
                <table class="details-table">
                    <tr>
                        <td class="details-label">Booking UID:</td>
                        <td class="details-value" style="color: #FF561C; font-family: monospace;">' . esc($inmate->inmates_uid ?: ("IN" . str_pad($inmate->inmates_id, 6, "0", STR_PAD_LEFT))) . '</td>
                    </tr>
                    <tr>
                        <td class="details-label">Hostel Building:</td>
                        <td class="details-value">' . esc($buildingName) . '</td>
                    </tr>
                    <tr>
                        <td class="details-label">Room Assigned:</td>
                        <td class="details-value">' . esc($roomName) . '</td>
                    </tr>
                    <tr>
                        <td class="details-label">Check-in Date:</td>
                        <td class="details-value">' . date("d M Y", strtotime($inmate->inmates_check_in_date)) . '</td>
                    </tr>
                    ' . $checkOutRow . '
                </table>
            </div>

            <!-- Inmate Account Details Box -->
            <div class="cred-box">
                <div class="cred-title">Your Inmate Account Details</div>
                <table class="cred-table">
                    <tr style="border-bottom: 1px solid #ffdcd1;">
                        <td style="color: #6b7280;">Username:</td>
                        <td style="font-weight: 700; color: #111827; font-family: monospace; text-align: right;">' . esc($username) . '</td>
                    </tr>
                    <tr style="border-bottom: 1px solid #ffdcd1;">
                        <td style="color: #6b7280;">Email Address:</td>
                        <td style="font-weight: 700; color: #111827; text-align: right;">' . esc($email) . '</td>
                    </tr>
                    <tr>
                        <td style="color: #6b7280;">Phone Number:</td>
                        <td style="font-weight: 700; color: #111827; text-align: right;">' . esc($phone ?: $inmate->inmates_phone_no) . '</td>
                    </tr>
                </table>
                <p style="font-size: 13px; color: #4b5563; line-height: 1.5; margin: 14px 0 0 0;">
                    For your security, please click the button below to create your own login password. This one-time link is valid for <strong>48 hours</strong>.
                </p>
            </div>

            <div class="btn-wrapper">
                <a href="' . esc($setPasswordUrl) . '" class="btn" target="_blank">Set Your Login Password</a>
            </div>

            <p style="font-size: 11px; color: #6b7280; word-break: break-all; text-align: center; margin-top: 12px;">
                If the button does not work, copy and open this link:<br>
                <a href="' . esc($setPasswordUrl) . '" style="color: #FF561C;">' . esc($setPasswordUrl) . '</a>
            </p>

            <p style="font-size: 12px; color: #6b7280; line-height: 1.5; margin-top: 20px; text-align: center;">
                If the link expires, you can always use <strong>Reset Password?</strong> on the portal login screen via Email OTP.
            </p>
        </div>

        <div class="footer">
            <strong>Saiyoojyam Ladies Hostels</strong><br>
            Kakkanad, Kochi, Kerala
        </div>
    </div>
</body>
</html>';

                $emailService->setMessage($htmlMessage);
                $emailSent = $emailService->send(false);
                if (!$emailSent) {
                    $emailError = $emailService->printDebugger(["headers"]);
                    log_message("error", "[ApproveBooking] Email send error: " . $emailError);
                }
            } catch (\Throwable $e) {
                $emailError = $e->getMessage();
                log_message("error", "[ApproveBooking] Email exception: " . $emailError);
            }
        }

        $successMsg = "Booking request approved successfully! Inmate is now officially active. Account created -> Username: " . $username . ", Email: " . $email;
        if ($emailSent) {
            $successMsg .= ". An approval email with a password setup link has been sent to " . $email . ".";
        } elseif ($emailError) {
            $successMsg .= " (Note: Could not send email notification: " . strip_tags($emailError) . ")";
        }

        if ($isAjax) {
            return $this->response->setJSON([
                "status"  => true,
                "message" => $successMsg,
                "data"    => [
                    "inmates_id"  => $inmateId,
                    "username"    => $username,
                    "email"       => $email,
                    "phone"       => $phone,
                    "inmate_name" => $inmate->inmates_name,
                    "receipt_url" => base_url("Admin/Inmates/Receipt/" . $inmateId),
                ],
            ]);
        }

        return redirect()->to(base_url("Admin/Home"))->with("success", $successMsg);
    }

    public function RejectBooking()
    {
        $isAjax = $this->request->isAJAX() || $this->request->getPost("is_ajax") || ($this->request->getHeaderLine("X-Requested-With") === "XMLHttpRequest");

        $inmateId = (int) $this->request->getPost("inmates_id");
        if ($inmateId <= 0) {
            $msg = "Invalid booking ID.";
            if ($isAjax) {
                return $this->response->setStatusCode(400)->setJSON(["status" => false, "message" => $msg]);
            }
            return redirect()->back()->with("error", $msg);
        }

        $db = \Config\Database::connect();
        $inmate = $db->table("saiyoojyam_inmates")->where("inmates_id", $inmateId)->get()->getRow();
        if (!$inmate) {
            $msg = "Inmate record not found.";
            if ($isAjax) {
                return $this->response->setStatusCode(404)->setJSON(["status" => false, "message" => $msg]);
            }
            return redirect()->back()->with("error", $msg);
        }

        if ($inmate->inmates_status === "rejected") {
            $msg = "This booking request has already been rejected.";
            if ($isAjax) {
                return $this->response->setStatusCode(400)->setJSON(["status" => false, "message" => $msg]);
            }
            return redirect()->back()->with("error", $msg);
        }

        // Ensure column enum supports 'rejected'
        try {
            $colRes = $db->query("SHOW COLUMNS FROM saiyoojyam_inmates LIKE 'inmates_status'")->getRow();
            if ($colRes && stripos($colRes->Type, "'rejected'") === false) {
                $db->query("ALTER TABLE saiyoojyam_inmates MODIFY COLUMN inmates_status ENUM('pending','active','checked_out','rejected','cancelled') NOT NULL DEFAULT 'pending'");
            }
        } catch (\Throwable $e) {}

        $db->table("saiyoojyam_inmates")->where("inmates_id", $inmateId)->update([
            "inmates_status"         => "rejected",
            "inmates_check_out_date" => date('Y-m-d'),
        ]);

        // Send Rejection Email to User with Hostel Contact Details
        $buildingRow = $db->table("saiyoojyam_building")->where("building_id", (int) $inmate->inmates_building)->get()->getRow();
        $roomRow     = $db->table("saiyoojyam_rooms")->where("rooms_id", (int) $inmate->inmates_rooms)->get()->getRow();
        $buildingName = $buildingRow ? $buildingRow->building_name : "Saiyoojyam Ladies Hostels";
        $roomName     = $roomRow ? "Room " . $roomRow->rooms_name : "Room #" . $inmate->inmates_rooms;
        $bookingUid   = $inmate->inmates_uid ?: ("IN" . str_pad($inmate->inmates_id, 6, "0", STR_PAD_LEFT));
        $checkInText  = (!empty($inmate->inmates_check_in_date) && $inmate->inmates_check_in_date !== "0000-00-00")
            ? date("d M Y", strtotime($inmate->inmates_check_in_date))
            : "-";

        $checkOutRow = "";
        if ((int) $inmate->inmates_duration_of_stay === 1 && !empty($inmate->inmates_check_out_date) && $inmate->inmates_check_out_date !== "0000-00-00") {
            $checkOutRow = '<tr>
                        <td class="details-label">Check-out Date:</td>
                        <td class="details-value">' . date("d M Y", strtotime($inmate->inmates_check_out_date)) . '</td>
                    </tr>';
        }

        $contact = $this->getHostelContactDetails($db, $buildingRow);
        $contactRowsHtml = "";

        if (!empty($contact["phones"])) {
            $contactRowsHtml .= '<tr>
                        <td style="color:#6b7280;padding:6px 0;vertical-align:top;">Phone:</td>
                        <td style="font-weight:700;color:#111827;text-align:right;padding:6px 0;">' . esc(implode(' / ', $contact["phones"])) . '</td>
                    </tr>';
        }

        if (!empty($contact["whatsapp"])) {
            $waDigits = preg_replace('/[^0-9]/', '', $contact["whatsapp"]);
            if (strlen($waDigits) === 11 && str_starts_with($waDigits, '0')) {
                $waDigits = substr($waDigits, 1);
            }
            if (strlen($waDigits) === 10) {
                $waDigits = '91' . $waDigits;
            }
            $waValueHtml = (strlen($waDigits) >= 10 && strlen($waDigits) <= 15)
                ? '<a href="' . esc('https://wa.me/' . $waDigits) . '" target="_blank" style="color:#15803d;font-weight:700;text-decoration:none;">' . esc($contact["whatsapp"]) . '</a>'
                : esc($contact["whatsapp"]);
            $contactRowsHtml .= '<tr>
                        <td style="color:#6b7280;padding:6px 0;vertical-align:top;">WhatsApp:</td>
                        <td style="font-weight:700;color:#111827;text-align:right;padding:6px 0;">' . $waValueHtml . '</td>
                    </tr>';
        }

        if (!empty($contact["email"])) {
            $contactRowsHtml .= '<tr>
                        <td style="color:#6b7280;padding:6px 0;vertical-align:top;">Email:</td>
                        <td style="font-weight:700;color:#111827;text-align:right;padding:6px 0;">' . esc($contact["email"]) . '</td>
                    </tr>';
        }

        if (!empty($contact["address"])) {
            $contactRowsHtml .= '<tr>
                        <td style="color:#6b7280;padding:6px 0;vertical-align:top;">Hostel Address:</td>
                        <td style="font-weight:600;color:#111827;text-align:right;padding:6px 0;max-width:300px;">' . nl2br(esc($contact["address"])) . '</td>
                    </tr>';
        }

        if (!empty($contact["website"])) {
            $contactRowsHtml .= '<tr>
                        <td style="color:#6b7280;padding:6px 0;vertical-align:top;">Website:</td>
                        <td style="font-weight:600;color:#111827;text-align:right;padding:6px 0;">' . esc($contact["website"]) . '</td>
                    </tr>';
        }

        $email      = trim((string) ($inmate->inmates_email ?? ""));
        $emailSent  = false;
        $emailError = null;

        if (!empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                $emailService = $this->initBookingEmailService();
                $emailService->setTo($email);
                $emailService->setSubject("Booking Request Update - Saiyoojyam Ladies Hostels");

                $htmlMessage = '<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background-color: #f7f7f9; margin: 0; padding: 24px; color: #1f2937; }
        .container { max-width: 580px; margin: 0 auto; background: #ffffff; border-radius: 16px; overflow: hidden; box-shadow: 0 6px 24px rgba(0,0,0,0.07); border: 1px solid #eaeaea; }
        .header { background: linear-gradient(135deg, #FF561C 0%, #e0450d 100%); padding: 30px 24px; text-align: center; color: #ffffff; }
        .header h1 { margin: 0 0 8px 0; font-size: 23px; font-weight: 700; }
        .header p { margin: 0; font-size: 14px; opacity: 0.95; }
        .content { padding: 32px 28px; }
        .greeting { font-size: 16px; font-weight: 700; margin-bottom: 12px; color: #111827; }
        .intro { font-size: 14px; line-height: 1.6; color: #4b5563; margin-bottom: 22px; }
        .details-card { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 12px; padding: 18px; margin-bottom: 22px; }
        .details-title { font-size: 12px; font-weight: 700; text-transform: uppercase; color: #6b7280; margin-bottom: 10px; letter-spacing: 0.5px; }
        .details-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .details-table td { padding: 6px 0; }
        .details-label { color: #6b7280; }
        .details-value { font-weight: 600; color: #111827; text-align: right; }
        .contact-box { background: #fff5f2; border: 1.5px solid #ffd4c4; border-radius: 12px; padding: 20px; margin: 22px 0 8px 0; }
        .contact-title { font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #c23807; margin-bottom: 8px; }
        .contact-note { font-size: 13px; color: #4b5563; line-height: 1.55; margin: 0 0 12px 0; }
        .contact-table { width: 100%; border-collapse: collapse; font-size: 13px; border-top: 1px solid #ffdcd1; }
        .footer { background: #f9fafb; padding: 20px 24px; text-align: center; font-size: 12px; color: #6b7280; border-top: 1px solid #e5e7eb; line-height: 1.5; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Booking Request Rejected</h1>
            <p>Saiyoojyam Ladies Hostels</p>
        </div>
        <div class="content">
            <div class="greeting">Dear ' . esc($inmate->inmates_name) . ',</div>
            <div class="intro">
                We regret to inform you that your online room booking request at <strong>Saiyoojyam Ladies Hostels</strong> has been <strong>rejected</strong> by the hostel administration.
            </div>

            <div class="details-card">
                <div class="details-title">Booking Details</div>
                <table class="details-table">
                    <tr>
                        <td class="details-label">Booking UID:</td>
                        <td class="details-value" style="color: #dc2626; font-family: monospace;">' . esc($bookingUid) . '</td>
                    </tr>
                    <tr>
                        <td class="details-label">Hostel Building:</td>
                        <td class="details-value">' . esc($buildingName) . '</td>
                    </tr>
                    <tr>
                        <td class="details-label">Room Requested:</td>
                        <td class="details-value">' . esc($roomName) . '</td>
                    </tr>
                    <tr>
                        <td class="details-label">Check-in Date:</td>
                        <td class="details-value">' . esc($checkInText) . '</td>
                    </tr>
                    ' . $checkOutRow . '
                    <tr>
                        <td class="details-label">Status:</td>
                        <td class="details-value" style="color: #dc2626; font-weight: 700;">Rejected</td>
                    </tr>
                </table>
            </div>

            <div class="contact-box">
                <div class="contact-title">For More Details, Contact Hostel</div>
                <p class="contact-note">
                    If you need any further information or assistance regarding your booking or room availability, please contact the hostel administration directly using the details below:
                </p>
                <table class="contact-table">
                    ' . $contactRowsHtml . '
                </table>
            </div>
        </div>

        <div class="footer">
            <strong>Saiyoojyam Ladies Hostels</strong><br>
            Kakkanad, Kochi, Kerala
        </div>
    </div>
</body>
</html>';

                $altLines = [
                    "Dear " . ($inmate->inmates_name ?: "Guest") . ",",
                    "",
                    "We regret to inform you that your online room booking request at Saiyoojyam Ladies Hostels has been rejected by the hostel administration.",
                    "",
                    "Booking Details:",
                    "- Booking UID: " . $bookingUid,
                    "- Hostel Building: " . $buildingName,
                    "- Room Requested: " . $roomName,
                    "- Check-in Date: " . $checkInText,
                    "- Status: Rejected",
                    "",
                    "For more details, please contact the hostel administration:",
                ];
                if (!empty($contact["phones"])) {
                    $altLines[] = "- Phone: " . implode(" / ", $contact["phones"]);
                }
                if (!empty($contact["whatsapp"])) {
                    $altLines[] = "- WhatsApp: " . $contact["whatsapp"];
                }
                if (!empty($contact["email"])) {
                    $altLines[] = "- Email: " . $contact["email"];
                }
                if (!empty($contact["address"])) {
                    $altLines[] = "- Address: " . preg_replace("/\s+/", " ", $contact["address"]);
                }

                $emailService->setMessage($htmlMessage);
                $emailService->setAltMessage(implode("\r\n", $altLines));
                $emailSent = $emailService->send(false);
                if (!$emailSent) {
                    $emailError = $emailService->printDebugger(["headers", "subject"]);
                    log_message("error", "[RejectBooking] Email send error for inmate {$inmateId} ({$email}): " . $emailError);
                } else {
                    $smtpDebug = trim(strip_tags($emailService->printDebugger([])));
                    log_message("info", "[RejectBooking] Rejection email sent to {$email} for inmate {$inmateId} | SMTP: " . preg_replace("/\s+/", " ", $smtpDebug));
                }
            } catch (\Throwable $e) {
                $emailError = $e->getMessage();
                log_message("error", "[RejectBooking] Email exception: " . $emailError);
            }
        }

        $successMsg = "Booking request has been rejected.";
        if ($emailSent) {
            $successMsg .= " A notification email has been sent to " . $email . ".";
        } elseif ($emailError) {
            $successMsg .= " (Note: Could not send email notification: " . strip_tags($emailError) . ")";
        } elseif (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $successMsg .= " (Note: No valid email address on this booking, so no email was sent.)";
        }

        if ($isAjax) {
            return $this->response->setJSON(["status" => true, "message" => $successMsg]);
        }
        return redirect()->to(base_url("Admin/Home"))->with("success", $successMsg);
    }

    /**
     * Initialize shared SMTP email service for booking notifications.
     */
    private function initBookingEmailService()
    {
        $emailService = \Config\Services::email(null, false);
        $emailService->initialize([
            "SMTPHost"   => "smtp.gmail.com",
            "SMTPUser"   => "websolutionstechsoft@gmail.com",
            "SMTPPass"   => "auugkahjshqosnrv",
            "SMTPPort"   => 587,
            "SMTPCrypto" => "tls",
            "protocol"   => "smtp",
            "fromEmail"  => "websolutionstechsoft@gmail.com",
            "fromName"   => "Saiyoojyam Ladies Hostels",
            "mailType"   => "html",
            "CRLF"       => "\r\n",
            "newline"    => "\r\n",
        ]);
        $emailService->setFrom("websolutionstechsoft@gmail.com", "Saiyoojyam Ladies Hostels");

        return $emailService;
    }

    /**
     * Fetch hostel contact information from saiyoojyam_contact with fallback to saiyoojyam_about.
     */
    private function getHostelContactDetails($db, $buildingRow = null): array
    {
        $contactRow = null;
        if ($db->tableExists("saiyoojyam_contact")) {
            $contactRow = $db->table("saiyoojyam_contact")->where("contact_id", 1)->get()->getRow();
            if (!$contactRow) {
                $contactRow = $db->table("saiyoojyam_contact")->get()->getRow();
            }
        }

        $aboutRow = null;
        if ($db->tableExists("saiyoojyam_about")) {
            $aboutRow = $db->table("saiyoojyam_about")->get()->getRow();
        }

        $phones = [];
        if ($contactRow) {
            foreach (["contact_phone1", "contact_phone2", "contact_phone3"] as $col) {
                $val = trim((string) ($contactRow->{$col} ?? ""));
                if ($val !== "" && !in_array($val, $phones, true)) {
                    $phones[] = $val;
                }
            }
        }
        if (empty($phones) && $aboutRow && !empty($aboutRow->office_phone)) {
            $phones[] = trim((string) $aboutRow->office_phone);
        }
        if (empty($phones)) {
            $phones[] = "+91 8129339122";
            $phones[] = "+91 7034111368";
        }

        $whatsapp = trim((string) ($buildingRow->building_whatsapp ?? ""));
        if ($whatsapp === "" && $contactRow) {
            $whatsapp = trim((string) ($contactRow->contact_whats_app ?? ""));
        }
        if ($whatsapp === "" && $aboutRow) {
            $whatsapp = trim((string) ($aboutRow->cta_whatsapp_number ?? ""));
        }

        $email = "";
        if ($contactRow) {
            foreach (["contact_email1", "contact_email2"] as $col) {
                $val = trim((string) ($contactRow->{$col} ?? ""));
                if ($val !== "" && filter_var($val, FILTER_VALIDATE_EMAIL)) {
                    $email = $val;
                    break;
                }
            }
        }
        if ($email === "" && $aboutRow && !empty($aboutRow->office_email)) {
            $email = trim((string) $aboutRow->office_email);
        }
        if ($email === "") {
            $email = "saiyoojyam@gmail.com";
        }

        $address = trim((string) ($contactRow->contact_adress ?? ""));
        if ($address === "" && $aboutRow) {
            $address = trim((string) ($aboutRow->office_address ?? ""));
        }
        if ($address === "") {
            $address = "Prathibha Layout, Second Cross Road, Block Panchayath Office Road, Kusumagiri P.O., Kakkanad, Kochi - 682030";
        }

        $website = trim((string) ($aboutRow->office_website ?? ""));

        return [
            "phones"   => $phones,
            "whatsapp" => $whatsapp,
            "email"    => $email,
            "address"  => $address,
            "website"  => $website,
        ];
    }

    /**
     * Download Sample Excel Template for Inmates Import
     */
    public function DownloadSample()
    {
        $db = \Config\Database::connect();
        $buildings = $db->table('saiyoojyam_building')->orderBy('building_name', 'ASC')->get()->getResult();
        $rooms = $db->table('saiyoojyam_rooms')->orderBy('rooms_name', 'ASC')->get()->getResult();
        $roomTypes = $db->table('saiyoojyam_room_type')->orderBy('room_type_name', 'ASC')->get()->getResult();

        $roomTypeMap = [];
        foreach ($roomTypes as $rt) {
            $roomTypeMap[$rt->room_type_id] = $rt->room_type_name;
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        // Sheet 1: Inmates Import Template
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Inmates Import Template');

        $headers = [
            'A1' => 'Full Name *',
            'B1' => 'Age',
            'C1' => 'Phone Number *',
            'D1' => 'WhatsApp Number',
            'E1' => 'Email',
            'F1' => 'Building Name *',
            'G1' => 'Room Name *',
            'H1' => 'Join Date (YYYY-MM-DD)',
            'I1' => 'Duration of Stay',
            'J1' => 'Check Out Date (YYYY-MM-DD)',
            'K1' => 'Place of Work / College',
            'L1' => 'Guardian Name',
            'M1' => 'Relation',
            'N1' => 'Guardian Contact',
            'O1' => 'Inmate UID (Optional - For Update)'
        ];

        foreach ($headers as $cell => $text) {
            $sheet->setCellValue($cell, $text);
            $sheet->getStyle($cell)->getFont()->setBold(true);
            $sheet->getStyle($cell)->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFF1F5F9');
        }

        // Add prefilled sample rows using actual database buildings and rooms
        $sampleData = [
            ['Ananya Sharma', 22, '9876543210', '9876543210', 'ananya.s@example.com', 'Long Term', 'Infopark Kochi', 'Rajesh Sharma', 'Father', '9876543211'],
            ['Sneha Patel', 24, '9876543220', '9876543220', 'sneha.p@example.com', 'Long Term', 'TCS Kakkanad', 'Mahesh Patel', 'Father', '9876543221'],
            ['Pooja Nair', 21, '9876543230', '9876543230', 'pooja.n@example.com', 'Long Term', 'Rajagiri College', 'Suresh Nair', 'Guardian', '9876543231'],
            ['Riya Joseph', 25, '9876543240', '9876543240', 'riya.j@example.com', 'Short Term', 'Wipro Technologies', 'Joseph Varghese', 'Father', '9876543241'],
        ];

        $buildingRoomPairs = [];
        foreach ($buildings as $b) {
            $bRooms = array_filter($rooms, function($r) use ($b) {
                return (int)$r->rooms_building === (int)$b->building_id;
            });
            foreach ($bRooms as $r) {
                $buildingRoomPairs[] = ['building' => $b->building_name, 'room' => $r->rooms_name];
                if (count($buildingRoomPairs) >= 4) break 2;
            }
        }

        $today = date('Y-m-d');
        $nextMonth = date('Y-m-d', strtotime('+30 days'));

        $rowIndex = 2;
        for ($i = 0; $i < count($sampleData); $i++) {
            $pair = !empty($buildingRoomPairs) ? $buildingRoomPairs[$i % count($buildingRoomPairs)] : ['building' => 'Saiyoojyam Annex', 'room' => '1A-ANX'];
            $sample = $sampleData[$i];

            $sheet->setCellValue('A' . $rowIndex, $sample[0]);
            $sheet->setCellValue('B' . $rowIndex, $sample[1]);
            $sheet->setCellValueExplicit('C' . $rowIndex, $sample[2], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('D' . $rowIndex, $sample[3], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('E' . $rowIndex, $sample[4]);
            $sheet->setCellValue('F' . $rowIndex, $pair['building']);
            $sheet->setCellValue('G' . $rowIndex, $pair['room']);
            $sheet->setCellValue('H' . $rowIndex, $today);
            $sheet->setCellValue('I' . $rowIndex, $sample[5]);
            $sheet->setCellValue('J' . $rowIndex, ($sample[5] === 'Short Term') ? $nextMonth : '');
            $sheet->setCellValue('K' . $rowIndex, $sample[6]);
            $sheet->setCellValue('L' . $rowIndex, $sample[7]);
            $sheet->setCellValue('M' . $rowIndex, $sample[8]);
            $sheet->setCellValueExplicit('N' . $rowIndex, $sample[9], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('O' . $rowIndex, '');

            $rowIndex++;
        }

        foreach (range('A', 'O') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Sheet 2: Reference Guide - Available Buildings & Rooms
        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('Reference Guide - Rooms');
        $refHeaders = [
            'A1' => 'Building Name',
            'B1' => 'Room Name',
            'C1' => 'Room Type',
            'D1' => 'Capacity',
            'E1' => 'Building ID',
            'F1' => 'Room ID'
        ];

        foreach ($refHeaders as $cell => $text) {
            $refSheet->setCellValue($cell, $text);
            $refSheet->getStyle($cell)->getFont()->setBold(true);
            $refSheet->getStyle($cell)->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFE2E8F0');
        }

        $refRow = 2;
        foreach ($buildings as $b) {
            $bRooms = array_filter($rooms, function($r) use ($b) {
                return (int)$r->rooms_building === (int)$b->building_id;
            });
            if (empty($bRooms)) {
                $refSheet->setCellValue('A' . $refRow, $b->building_name);
                $refSheet->setCellValue('B' . $refRow, '(No rooms created)');
                $refSheet->setCellValue('C' . $refRow, '-');
                $refSheet->setCellValue('D' . $refRow, '-');
                $refSheet->setCellValue('E' . $refRow, $b->building_id);
                $refSheet->setCellValue('F' . $refRow, '-');
                $refRow++;
            } else {
                foreach ($bRooms as $r) {
                    $refSheet->setCellValue('A' . $refRow, $b->building_name);
                    $refSheet->setCellValue('B' . $refRow, $r->rooms_name);
                    $refSheet->setCellValue('C' . $refRow, $roomTypeMap[$r->rooms_type] ?? '-');
                    $refSheet->setCellValue('D' . $refRow, $r->rooms_capacity);
                    $refSheet->setCellValue('E' . $refRow, $b->building_id);
                    $refSheet->setCellValue('F' . $refRow, $r->rooms_id);
                    $refRow++;
                }
            }
        }

        foreach (range('A', 'F') as $col) {
            $refSheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Sheet 3: Import Instructions
        $instSheet = $spreadsheet->createSheet();
        $instSheet->setTitle('Import Instructions');
        $instSheet->setCellValue('A1', 'Field');
        $instSheet->setCellValue('B1', 'Requirement');
        $instSheet->setCellValue('C1', 'Description & Accepted Values');
        foreach (range('A', 'C') as $col) {
            $instSheet->getStyle($col . '1')->getFont()->setBold(true);
            $instSheet->getStyle($col . '1')->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFE2E8F0');
        }

        $instructions = [
            ['Full Name', 'Required', 'Resident full name.'],
            ['Age', 'Optional', 'Age in years (e.g., 22). Leave blank if not available.'],
            ['Phone Number', 'Required', 'Mobile number.'],
            ['WhatsApp Number', 'Optional', 'If left blank, will automatically use Phone Number.'],
            ['Email', 'Optional', 'Must be a valid email. Unique among active residents.'],
            ['Building Name', 'Required', 'Name of the building as shown in "Reference Guide - Rooms" tab (or building ID).'],
            ['Room Name', 'Required', 'Room name as shown in "Reference Guide - Rooms" tab (or room ID). Room Type and Tariffs are automatically resolved.'],
            ['Join Date', 'Optional', 'Date format: YYYY-MM-DD or DD/MM/YYYY. If blank, defaults to today.'],
            ['Duration of Stay', 'Optional', 'Enter "Long Term" or "Short Term". Defaults to "Long Term".'],
            ['Check Out Date', 'Optional', 'Only required for Short Term stay. Leave blank for Long Term.'],
            ['Place of Work / College', 'Optional', 'Company or college name.'],
            ['Guardian Name', 'Optional', 'Parent or guardian full name.'],
            ['Relation', 'Optional', 'e.g., Father, Mother, Guardian.'],
            ['Guardian Contact', 'Optional', 'Emergency contact phone number.'],
            ['Inmate UID', 'Optional (Update)', 'Existing resident UID (e.g., IN000123) to update their record when "Update existing inmates" is enabled. Matching also works by Phone, Email, or Name + Room without creating duplicates.']
        ];

        $iRow = 2;
        foreach ($instructions as $ins) {
            $instSheet->setCellValue('A' . $iRow, $ins[0]);
            $instSheet->setCellValue('B' . $iRow, $ins[1]);
            $instSheet->setCellValue('C' . $iRow, $ins[2]);
            $iRow++;
        }
        foreach (range('A', 'C') as $col) {
            $instSheet->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        $fileName = 'Inmates_Import_Template_' . date('Ymd_His') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }

    /**
     * Import Inmates from Excel / CSV file
     */
    public function Import()
    {
        if ($this->request->getMethod() !== 'POST') {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Invalid request method.'
            ]);
        }

        $file = $this->request->getFile('excel_file');
        if (!$file || !$file->isValid()) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Please select a valid Excel or CSV file to upload.'
            ]);
        }

        $ext = strtolower($file->getClientExtension());
        if (!in_array($ext, ['xlsx', 'xls', 'csv'])) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Invalid file format (' . $ext . '). Supported formats: .xlsx, .xls, .csv'
            ]);
        }

        $skipDuplicates = ($this->request->getPost('skip_duplicates') == '1');
        $updateExisting = ($this->request->getPost('update_existing') == '1');
        $ignoreCapacity = ($this->request->getPost('ignore_capacity') == '1');

        $normalize = static function ($value): string {
            return strtolower(preg_replace('/\s+/', ' ', trim((string)$value)));
        };

        $colMap = [
            'uid'              => null,
            'name'             => 0,
            'age'              => 1,
            'phone'            => 2,
            'whatsapp'         => 3,
            'email'            => 4,
            'building'         => 5,
            'room'             => 6,
            'room_type'        => null,
            'join_date'        => 7,
            'duration'         => 8,
            'checkout_date'    => 9,
            'work'             => 10,
            'caution_deposit'  => null,
            'guardian_name'    => 11,
            'relation'         => 12,
            'guardian_contact' => 13,
        ];

        $detectHeadersInRow = static function (array $row) use ($colMap, $normalize): array {
            $map = array_fill_keys(array_keys($colMap), null);
            $matchedCount = 0;

            foreach ($row as $cIdx => $cVal) {
                $colName = $normalize($cVal);
                if ($colName === '') continue;

                // Check specific/prefixed columns BEFORE generic 'building' / 'room' / 'name' / 'phone' / 'age'
                if (
                    preg_match('/\b(uid|inmate uid|inmate_uid|booking uid|inmate id|ref no|reference)\b/', $colName) &&
                    !str_contains($colName, 'building') &&
                    !str_contains($colName, 'room')
                ) {
                    $map['uid'] = $cIdx;
                    $matchedCount++;
                } elseif ((str_contains($colName, 'guardian') || str_contains($colName, 'parent') || str_contains($colName, 'emergency')) && (str_contains($colName, 'contact') || str_contains($colName, 'phone') || str_contains($colName, 'mobile') || str_contains($colName, 'number'))) {
                    $map['guardian_contact'] = $cIdx;
                    $matchedCount++;
                } elseif ((str_contains($colName, 'guardian') || str_contains($colName, 'parent')) && str_contains($colName, 'name')) {
                    $map['guardian_name'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'relation')) {
                    $map['relation'] = $cIdx;
                    $matchedCount++;
                } elseif ((str_contains($colName, 'building') || str_contains($colName, 'room')) && str_contains($colName, 'type') || str_contains($colName, 'sharing')) {
                    $map['room_type'] = $cIdx;
                    $matchedCount++;
                } elseif ((str_contains($colName, 'building') || str_contains($colName, 'hostel') || str_contains($colName, 'property')) && !preg_match('/\b(resident|residents|inmate|inmates|student|students|hosteler|hostelers|hostelite|hostelites|member|members)\b/', $colName)) {
                    $map['building'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'room') && !str_contains($colName, 'type') && !str_contains($colName, 'roommate')) {
                    $map['room'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'caution') || str_contains($colName, 'deposit')) {
                    $map['caution_deposit'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'work') || str_contains($colName, 'college') || str_contains($colName, 'institute') || str_contains($colName, 'company')) {
                    $map['work'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'whatsapp') || str_contains($colName, 'whats app')) {
                    $map['whatsapp'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'email') || str_contains($colName, 'e-mail') || (str_contains($colName, 'mail') && !str_contains($colName, 'address'))) {
                    $map['email'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'join') || str_contains($colName, 'check in') || str_contains($colName, 'check_in') || str_contains($colName, 'admission date')) {
                    $map['join_date'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'duration') || str_contains($colName, 'stay')) {
                    $map['duration'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'checkout') || str_contains($colName, 'check out') || str_contains($colName, 'check_out')) {
                    $map['checkout_date'] = $cIdx;
                    $matchedCount++;
                } elseif (preg_match('/\bage\b/', $colName)) {
                    $map['age'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'phone') || str_contains($colName, 'mobile') || str_contains($colName, 'contact')) {
                    $map['phone'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'name') || preg_match('/\b(resident|residents|inmate|inmates|student|students|tenant|tenants|guest|guests|member|members|occupant|occupants|hosteler|hostelers|hostelite|hostelites|candidate|applicant|person|customer|client|boarder|user)\b/', $colName)) {
                    if ($map['name'] === null || str_contains($colName, 'full name') || str_contains($colName, 'resident') || str_contains($colName, 'inmate')) {
                        $map['name'] = $cIdx;
                    }
                    $matchedCount++;
                }
            }

            return ['map' => $map, 'count' => $matchedCount];
        };

        $readSheetRows = static function (\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, ?int $maxRows = null): array {
            $highestRow = $sheet->getHighestDataRow();
            if ($maxRows !== null) {
                $highestRow = min($highestRow, $maxRows);
            }
            $highestColumn = $sheet->getHighestDataColumn();
            $highestColumnIndex = min(100, \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn));

            $rows = [];
            for ($row = 1; $row <= $highestRow; $row++) {
                $rowData = [];
                for ($col = 1; $col <= $highestColumnIndex; $col++) {
                    $cell = $sheet->getCell([$col, $row]);
                    $val = $cell->getValue();

                    if (\PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
                        try {
                            $dateObj = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($val);
                            $val = $dateObj->format('Y-m-d');
                        } catch (\Throwable $e) {}
                    }
                    $rowData[] = $val;
                }
                $rows[] = $rowData;
            }
            return $rows;
        };

        $tempPath = $file->getTempName();
        $rawRows = [];

        try {
            if ($ext === 'csv') {
                $handle = fopen($tempPath, 'r');
                if ($handle !== false) {
                    $bom = fread($handle, 3);
                    if ($bom !== "\xEF\xBB\xBF") {
                        rewind($handle);
                    }
                    while (($data = fgetcsv($handle, 1000, ',')) !== false) {
                        $rawRows[] = $data;
                    }
                    fclose($handle);
                }
            } else {
                $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($tempPath);
                $reader->setReadDataOnly(false);
                $spreadsheet = $reader->load($tempPath);

                // Pick the best sheet containing resident data (preferring active sheet if it has a Name column)
                $activeIndex = $spreadsheet->getActiveSheetIndex();
                $selectedSheet = $spreadsheet->getActiveSheet();
                $bestScore = -1;
                $bestHasName = false;

                foreach ($spreadsheet->getAllSheets() as $sIdx => $candidateSheet) {
                    $titleLower = strtolower(trim($candidateSheet->getTitle()));
                    if (str_contains($titleLower, 'reference') || str_contains($titleLower, 'instruction')) {
                        continue;
                    }
                    $previewRows = $readSheetRows($candidateSheet, 5);
                    if (empty($previewRows)) continue;

                    $sheetBestCount = 0;
                    $sheetHasName = false;
                    foreach ($previewRows as $pRow) {
                        $det = $detectHeadersInRow($pRow);
                        if ($det['count'] > $sheetBestCount || ($det['count'] === $sheetBestCount && $det['map']['name'] !== null && !$sheetHasName)) {
                            $sheetBestCount = $det['count'];
                            $sheetHasName = ($det['map']['name'] !== null);
                        }
                    }

                    $isActive = ($sIdx === $activeIndex);
                    if (
                        ($sheetHasName && !$bestHasName) ||
                        ($sheetHasName === $bestHasName && $sheetBestCount > $bestScore) ||
                        ($sheetHasName === $bestHasName && $sheetBestCount === $bestScore && $isActive)
                    ) {
                        $bestHasName = $sheetHasName;
                        $bestScore = $sheetBestCount;
                        $selectedSheet = $candidateSheet;
                    }
                }

                $rawRows = $readSheetRows($selectedSheet);
            }
        } catch (\Throwable $e) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Error reading file: ' . $e->getMessage()
            ]);
        }

        if (empty($rawRows) || count($rawRows) < 2) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'The uploaded spreadsheet contains no data rows.'
            ]);
        }

        $db = \Config\Database::connect();
        $buildings = $db->table('saiyoojyam_building')->get()->getResult();
        $rooms = $db->table('saiyoojyam_rooms')->get()->getResult();
        $roomTypes = $db->table('saiyoojyam_room_type')->get()->getResult();
        $tariffs = $db->table('saiyoojyam_tariffs')->get()->getResult();

        // Building maps
        $buildingMap = [];
        $buildingNameById = [];
        foreach ($buildings as $b) {
            $buildingMap[(int)$b->building_id] = $b;
            $buildingNameById[(int)$b->building_id] = $b->building_name;
            $buildingMap[$normalize($b->building_name)] = $b;
            if (!empty($b->building_slug)) {
                $buildingMap[$normalize($b->building_slug)] = $b;
            }
        }

        // Room Type maps
        $roomTypeMapById = [];
        $roomTypeMapByBuildingAndName = [];
        $roomTypesByBuilding = [];
        foreach ($roomTypes as $rt) {
            $roomTypeMapById[(int)$rt->room_type_id] = $rt;
            $rtBId = (int)$rt->room_type_building_id;
            $roomTypeMapByBuildingAndName[$rtBId . '_' . $normalize($rt->room_type_name)] = $rt;
            $roomTypesByBuilding[$rtBId][] = $rt;
        }

        // Room maps
        $roomMapById = [];
        $roomMapByBuildingAndName = [];
        $roomMapByName = [];
        foreach ($rooms as $r) {
            $roomMapById[(int)$r->rooms_id] = $r;
            $normRName = $normalize($r->rooms_name);
            $key = (int)$r->rooms_building . '_' . $normRName;
            $roomMapByBuildingAndName[$key] = $r;
            if ($normRName !== '') {
                $roomMapByName[$normRName] = $r;
            }
        }

        // Header detection (scan first few non-empty rows in case Row 1 is a title row)
        $headerRowIdx = 0;
        $bestHeader = $detectHeadersInRow($rawRows[0]);
        $scanLimit = min(5, count($rawRows));
        for ($idx = 1; $idx < $scanLimit; $idx++) {
            $candidate = $detectHeadersInRow($rawRows[$idx]);
            if ($candidate['count'] > $bestHeader['count']) {
                $bestHeader = $candidate;
                $headerRowIdx = $idx;
            }
        }

        $hasDetectedHeader = ($bestHeader['count'] > 0);
        if ($hasDetectedHeader) {
            $colMap = $bestHeader['map'];
            $detectedHeaderLabels = [];
            foreach ($rawRows[$headerRowIdx] as $hIdx => $hVal) {
                $hTxt = trim((string)$hVal);
                if ($hTxt !== '') {
                    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($hIdx + 1);
                    $detectedHeaderLabels[] = "{$colLetter}: '{$hTxt}'";
                }
            }

            if ($colMap['name'] === null) {
                $foundStr = !empty($detectedHeaderLabels) ? implode(', ', $detectedHeaderLabels) : 'none';
                return $this->response->setJSON([
                    'status'         => false,
                    'message'        => "Could not find a 'Full Name' / 'Name' column in your spreadsheet. Found columns: [{$foundStr}]. If you are importing Rooms only, please use Rooms -> Import Excel / CSV.",
                    'imported_count' => 0,
                    'skipped_count'  => max(0, count($rawRows) - $headerRowIdx - 1),
                    'total_rows'     => max(0, count($rawRows) - $headerRowIdx - 1),
                    'logs'           => []
                ]);
            }

            $rawRows = array_slice($rawRows, $headerRowIdx + 1);
            $startRowNum = $headerRowIdx + 1;
        } else {
            $headerRow = array_shift($rawRows);
            $startRowNum = 1;
            if (is_numeric($headerRow[$colMap['age']] ?? '')) {
                array_unshift($rawRows, $headerRow);
                $startRowNum = 0;
            }
        }

        // Preload active/pending inmates from DB for strict duplicate prevention & updates
        $existingInmates = $db->table('saiyoojyam_inmates')
            ->select('inmates_id, inmates_uid, inmates_name, inmates_age, inmates_phone_no, inmates_whats_app_number, inmates_email, inmates_building, inmates_room_type, inmates_rooms, inmates_check_in_date, inmates_check_out_date, inmates_duration_of_stay, inmates_place_of_work, inmates_guardian_name, inmates_relation, inmates_guardian_contact, inmates_tariffs, inmates_admission_fee, inmates_caution_deposit, inmates_user_id, inmates_status')
            ->whereIn('inmates_status', ['active', 'pending'])
            ->get()
            ->getResult();

        $existingByUid        = [];
        $existingPhones       = [];
        $existingEmails       = [];
        $existingNameAndRoom  = [];
        $existingNameAndPhone = [];

        foreach ($existingInmates as $ex) {
            $rawUidKey = strtoupper(trim((string)($ex->inmates_uid ?? '')));
            if ($rawUidKey !== '') {
                $existingByUid[$rawUidKey] = $ex;
            }
            $rawP = trim((string)$ex->inmates_phone_no);
            if (!empty($rawP)) {
                $existingPhones[$rawP] = $ex;
                $cleanDigits = preg_replace('/\D/', '', $rawP);
                if (strlen($cleanDigits) >= 10) {
                    $existingPhones[substr($cleanDigits, -10)] = $ex;
                }
            }
            $rawE = strtolower(trim((string)$ex->inmates_email));
            if (!empty($rawE)) {
                $existingEmails[$rawE] = $ex;
            }
            $rawN = strtolower(trim((string)$ex->inmates_name));
            if (!empty($rawN)) {
                $nrKey = $rawN . '_' . (int)$ex->inmates_building . '_' . (int)$ex->inmates_rooms;
                $existingNameAndRoom[$nrKey] = $ex;
                if (!empty($rawP)) {
                    $npDigits = substr(preg_replace('/\D/', '', $rawP), -10);
                    $existingNameAndPhone[$rawN . '_' . $npDigits] = $ex;
                }
            }
        }

        // In-memory collections to prevent duplicate rows within the uploaded spreadsheet itself
        $seenFileUids         = [];
        $seenFilePhones       = [];
        $seenFileEmails       = [];
        $seenFileNameAndRoom  = [];
        $seenFileNameAndPhone = [];

        $importedCount         = 0;
        $updatedCount          = 0;
        $skippedCount          = 0;
        $createdBuildingsCount = 0;
        $createdRoomTypesCount = 0;
        $createdRoomsCount     = 0;
        $logs                  = [];
        $now                   = date('Y-m-d H:i:s');
        $today                 = date('Y-m-d');

        $inferCapacity = static function (string $rtName): int {
            if (preg_match('/\b(\d+)\s*share/i', $rtName, $m) || preg_match('/^(\d+)\b/', $rtName, $m)) {
                return max(1, (int)$m[1]);
            }
            if (stripos($rtName, 'single') !== false) return 1;
            if (stripos($rtName, 'double') !== false || stripos($rtName, 'twin') !== false) return 2;
            if (stripos($rtName, 'triple') !== false) return 3;
            return 4;
        };

        $rowNum = $startRowNum;
        foreach ($rawRows as $row) {
            $rowNum++;

            $nonEmpty = array_filter($row, function($v) { return trim((string)$v) !== ''; });
            if (empty($nonEmpty)) continue;

            $rawUid          = ($colMap['uid'] !== null && isset($row[$colMap['uid']])) ? strtoupper(trim((string)$row[$colMap['uid']])) : '';
            $name            = isset($colMap['name']) ? trim((string)($row[$colMap['name']] ?? '')) : '';
            $age             = isset($colMap['age']) ? trim((string)($row[$colMap['age']] ?? '')) : '';
            $phone           = isset($colMap['phone']) ? trim((string)($row[$colMap['phone']] ?? '')) : '';
            $whatsapp        = isset($colMap['whatsapp']) ? trim((string)($row[$colMap['whatsapp']] ?? '')) : '';
            $email           = isset($colMap['email']) ? trim((string)($row[$colMap['email']] ?? '')) : '';
            $rawBuilding     = isset($colMap['building']) ? preg_replace('/\s+/', ' ', trim((string)($row[$colMap['building']] ?? ''))) : '';
            $rawRoom         = isset($colMap['room']) ? preg_replace('/\s+/', ' ', trim((string)($row[$colMap['room']] ?? ''))) : '';
            $rawRoomType     = ($colMap['room_type'] !== null && isset($row[$colMap['room_type']])) ? preg_replace('/\s+/', ' ', trim((string)$row[$colMap['room_type']])) : '';
            $rawJoinDate     = isset($colMap['join_date']) ? trim((string)($row[$colMap['join_date']] ?? '')) : '';
            $rawDuration     = isset($colMap['duration']) ? trim((string)($row[$colMap['duration']] ?? '')) : '';
            $rawCheckoutDate = isset($colMap['checkout_date']) ? trim((string)($row[$colMap['checkout_date']] ?? '')) : '';
            $work            = isset($colMap['work']) ? trim((string)($row[$colMap['work']] ?? '')) : '';
            $rawCautionDep   = ($colMap['caution_deposit'] !== null && isset($row[$colMap['caution_deposit']])) ? trim((string)$row[$colMap['caution_deposit']]) : '';
            $guardianName    = isset($colMap['guardian_name']) ? trim((string)($row[$colMap['guardian_name']] ?? '')) : '';
            $relation        = isset($colMap['relation']) ? trim((string)($row[$colMap['relation']] ?? '')) : '';
            $guardianContact = isset($colMap['guardian_contact']) ? trim((string)($row[$colMap['guardian_contact']] ?? '')) : '';

            if (empty($phone) && !empty($whatsapp)) {
                $phone = $whatsapp;
            }
            if (empty($whatsapp) && !empty($phone)) {
                $whatsapp = $phone;
            }

            // Pre-check if row matches an existing inmate by UID (so partial UID updates can keep existing Building/Room/Name if blank)
            $uidMatchedInmate = null;
            if ($rawUid !== '') {
                if (isset($seenFileUids[$rawUid])) {
                    $prevRow = $seenFileUids[$rawUid];
                    $skippedCount++;
                    $logs[] = [
                        'row'     => $rowNum,
                        'status'  => 'skipped',
                        'message' => "Row $rowNum: Duplicate in spreadsheet skipped. UID '{$rawUid}' was already entered in row {$prevRow}."
                    ];
                    continue;
                }
                if (isset($existingByUid[$rawUid])) {
                    $uidMatchedInmate = $existingByUid[$rawUid];
                    if ($name === '') {
                        $name = trim((string)$uidMatchedInmate->inmates_name);
                    }
                    if ($rawBuilding === '' && !empty($uidMatchedInmate->inmates_building)) {
                        $rawBuilding = (string)$uidMatchedInmate->inmates_building;
                    }
                    if ($rawRoom === '' && !empty($uidMatchedInmate->inmates_rooms)) {
                        $rawRoom = (string)$uidMatchedInmate->inmates_rooms;
                    }
                } elseif ($updateExisting) {
                    $skippedCount++;
                    $logs[] = [
                        'row'     => $rowNum,
                        'status'  => 'skipped',
                        'message' => "Row $rowNum: Inmate UID '{$rawUid}' not found among active residents."
                    ];
                    continue;
                }
            }

            // 1. Validate required fields (Full Name, Building Name, Room Name)
            $missingFields = [];
            if ($name === '')        $missingFields[] = 'Full Name';
            if ($rawBuilding === '') $missingFields[] = 'Building Name';
            if ($rawRoom === '')     $missingFields[] = 'Room Name';

            if (!empty($missingFields)) {
                $skippedCount++;
                $hint = ($name === '' && $rawBuilding !== '' && $rawRoom !== '')
                    ? ' (If you are importing Rooms only, please use Rooms -> Import Excel / CSV.)'
                    : '';
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Missing required field(s): " . implode(', ', $missingFields) . '.' . $hint
                ];
                continue;
            }

            // Clean age (optional: defaults to 0 when blank)
            $ageInt = 0;
            if ($age !== '') {
                if (!is_numeric($age) || (int)$age <= 0 || (int)$age > 120) {
                    $skippedCount++;
                    $logs[] = [
                        'row'     => $rowNum,
                        'status'  => 'skipped',
                        'message' => "Row $rowNum: Invalid age '{$age}' for resident '{$name}'."
                    ];
                    continue;
                }
                $ageInt = (int)$age;
            }

            // Validate email format if provided
            if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Invalid email format '{$email}' for '{$name}'."
                ];
                continue;
            }

            // 2. Normalize identifiers for strict duplicate checking
            $cleanPhoneDigits = preg_replace('/\D/', '', $phone);
            $normPhone10 = (strlen($cleanPhoneDigits) >= 10) ? substr($cleanPhoneDigits, -10) : $cleanPhoneDigits;
            $cleanEmail = strtolower($email);
            $cleanName = strtolower(preg_replace('/\s+/', ' ', $name));

            // A. Check duplicates WITHIN the uploaded file itself (always enforced, even in update mode)
            if (!empty($normPhone10) && isset($seenFilePhones[$normPhone10])) {
                $prevRow = $seenFilePhones[$normPhone10];
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Duplicate in spreadsheet skipped ('{$name}'). Phone number '{$phone}' was already entered in row {$prevRow}."
                ];
                continue;
            }

            if (!empty($cleanEmail) && isset($seenFileEmails[$cleanEmail])) {
                $prevRow = $seenFileEmails[$cleanEmail];
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Duplicate in spreadsheet skipped ('{$name}'). Email '{$email}' was already entered in row {$prevRow}."
                ];
                continue;
            }

            $fileNpKey = !empty($normPhone10) ? ($cleanName . '_' . $normPhone10) : '';
            if (!empty($fileNpKey) && isset($seenFileNameAndPhone[$fileNpKey])) {
                $prevRow = $seenFileNameAndPhone[$fileNpKey];
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Duplicate in spreadsheet skipped ('{$name}'). Same resident name and phone was already entered in row {$prevRow}."
                ];
                continue;
            }

            // B. Match existing resident / Check duplicates against DB
            $matchedInmate = $uidMatchedInmate;
            if (!$matchedInmate && !empty($normPhone10) && (isset($existingPhones[$normPhone10]) || isset($existingPhones[$phone]))) {
                $matchedInmate = $existingPhones[$normPhone10] ?? $existingPhones[$phone];
            }
            if (!$matchedInmate && !empty($cleanEmail) && isset($existingEmails[$cleanEmail])) {
                $matchedInmate = $existingEmails[$cleanEmail];
            }
            $dbNpKey = !empty($normPhone10) ? ($cleanName . '_' . $normPhone10) : '';
            if (!$matchedInmate && !empty($dbNpKey) && isset($existingNameAndPhone[$dbNpKey])) {
                $matchedInmate = $existingNameAndPhone[$dbNpKey];
            }

            if ($matchedInmate) {
                if (!$updateExisting) {
                    $conflictReason = "already registered ({$matchedInmate->inmates_name}, {$matchedInmate->inmates_uid})";
                    if (!empty($normPhone10) && (isset($existingPhones[$normPhone10]) || isset($existingPhones[$phone]))) {
                        $conflictReason = "Phone number '{$phone}' is already registered to active resident {$matchedInmate->inmates_name} ({$matchedInmate->inmates_uid})";
                    } elseif (!empty($cleanEmail) && isset($existingEmails[$cleanEmail])) {
                        $conflictReason = "Email '{$email}' is already registered to active resident {$matchedInmate->inmates_name} ({$matchedInmate->inmates_uid})";
                    }
                    $skippedCount++;
                    $logs[] = [
                        'row'     => $rowNum,
                        'status'  => 'skipped',
                        'message' => "Row $rowNum: Duplicate resident skipped ('{$name}'). {$conflictReason}."
                    ];
                    continue;
                }

                // In update mode, verify provided Phone / Email / Name+Phone do NOT collide with a DIFFERENT resident
                $targetId = (int)$matchedInmate->inmates_id;
                if (!empty($normPhone10)) {
                    $phoneOwner = $existingPhones[$normPhone10] ?? ($existingPhones[$phone] ?? null);
                    if ($phoneOwner && (int)$phoneOwner->inmates_id !== $targetId) {
                        $skippedCount++;
                        $logs[] = [
                            'row'     => $rowNum,
                            'status'  => 'skipped',
                            'message' => "Row $rowNum: Duplicate conflict skipped ('{$name}'). Phone '{$phone}' already belongs to another resident ({$phoneOwner->inmates_name}, {$phoneOwner->inmates_uid})."
                        ];
                        continue;
                    }
                }
                if (!empty($cleanEmail)) {
                    $emailOwner = $existingEmails[$cleanEmail] ?? null;
                    if ($emailOwner && (int)$emailOwner->inmates_id !== $targetId) {
                        $skippedCount++;
                        $logs[] = [
                            'row'     => $rowNum,
                            'status'  => 'skipped',
                            'message' => "Row $rowNum: Duplicate conflict skipped ('{$name}'). Email '{$email}' already belongs to another resident ({$emailOwner->inmates_name}, {$emailOwner->inmates_uid})."
                        ];
                        continue;
                    }
                }
                if (!empty($dbNpKey)) {
                    $npOwner = $existingNameAndPhone[$dbNpKey] ?? null;
                    if ($npOwner && (int)$npOwner->inmates_id !== $targetId) {
                        $skippedCount++;
                        $logs[] = [
                            'row'     => $rowNum,
                            'status'  => 'skipped',
                            'message' => "Row $rowNum: Duplicate conflict skipped ('{$name}'). Name & phone already belong to another resident ({$npOwner->inmates_uid})."
                        ];
                        continue;
                    }
                }
            }

            // 3. Resolve Building (or insert if it does not exist)
            $matchedBuilding = null;
            $buildingCreatedNow = false;
            if (is_numeric($rawBuilding)) {
                if (isset($buildingMap[(int)$rawBuilding])) {
                    $matchedBuilding = $buildingMap[(int)$rawBuilding];
                } else {
                    $skippedCount++;
                    $logs[] = [
                        'row'     => $rowNum,
                        'status'  => 'skipped',
                        'message' => "Row $rowNum: Building ID '{$rawBuilding}' could not be found for '{$name}'."
                    ];
                    continue;
                }
            } else {
                $cleanB = $normalize($rawBuilding);
                if (isset($buildingMap[$cleanB])) {
                    $matchedBuilding = $buildingMap[$cleanB];
                } else {
                    $bSlug = $this->common_model->CreateSlug($rawBuilding, 'building_slug', 'saiyoojyam_building');
                    $newBuildingData = [
                        'building_name'            => $rawBuilding,
                        'building_slug'            => $bSlug,
                        'building_admission_fees'  => 0.00,
                        'building_caution_deposit' => 0.00,
                        'building_created_at'      => $today,
                        'building_updated_at'      => $today,
                    ];

                    try {
                        $newBuildingId = $this->common_model->InsertData('saiyoojyam_building', $newBuildingData);
                    } catch (\Throwable $bEx) {
                        $skippedCount++;
                        $logs[] = [
                            'row'     => $rowNum,
                            'status'  => 'skipped',
                            'message' => "Row $rowNum: Failed to create Building '{$rawBuilding}' for '{$name}': " . $bEx->getMessage()
                        ];
                        continue;
                    }

                    if ($newBuildingId && is_numeric($newBuildingId)) {
                        $matchedBuilding = (object)[
                            'building_id'              => (int)$newBuildingId,
                            'building_name'            => $rawBuilding,
                            'building_slug'            => $bSlug,
                            'building_admission_fees'  => 0.00,
                            'building_caution_deposit' => 0.00,
                        ];
                        $buildingMap[(int)$newBuildingId] = $matchedBuilding;
                        $buildingMap[$cleanB] = $matchedBuilding;
                        $buildingMap[$normalize($bSlug)] = $matchedBuilding;
                        $buildingNameById[(int)$newBuildingId] = $rawBuilding;
                        $buildings[] = $matchedBuilding;
                        $createdBuildingsCount++;
                        $buildingCreatedNow = true;
                    } else {
                        $skippedCount++;
                        $logs[] = [
                            'row'     => $rowNum,
                            'status'  => 'skipped',
                            'message' => "Row $rowNum: Could not create Building '{$rawBuilding}' for '{$name}'."
                        ];
                        continue;
                    }
                }
            }

            $bId = (int)$matchedBuilding->building_id;

            // 4. Resolve Room (or create Room Type + Room if they do not exist)
            $matchedRoom = null;
            $roomTypeCreatedNow = false;
            $roomCreatedNow = false;

            if (is_numeric($rawRoom) && isset($roomMapById[(int)$rawRoom]) && (int)$roomMapById[(int)$rawRoom]->rooms_building === $bId) {
                $matchedRoom = $roomMapById[(int)$rawRoom];
            } else {
                $cleanRoom = $normalize($rawRoom);
                $roomKey = $bId . '_' . $cleanRoom;

                if (isset($roomMapByBuildingAndName[$roomKey])) {
                    $matchedRoom = $roomMapByBuildingAndName[$roomKey];
                } elseif (isset($roomMapByName[$cleanRoom])) {
                    $conflictRoom = $roomMapByName[$cleanRoom];
                    $conflictBName = $buildingNameById[(int)$conflictRoom->rooms_building] ?? 'Another Building';
                    $skippedCount++;
                    $logs[] = [
                        'row'     => $rowNum,
                        'status'  => 'skipped',
                        'message' => "Row $rowNum: Room '{$rawRoom}' already exists in building '{$conflictBName}' (cannot duplicate in '{$matchedBuilding->building_name}') for '{$name}'."
                    ];
                    continue;
                } else {
                    // Ensure a Room Type exists for this Building
                    $matchedRoomType = null;
                    if ($rawRoomType !== '') {
                        if (is_numeric($rawRoomType) && isset($roomTypeMapById[(int)$rawRoomType]) && (int)$roomTypeMapById[(int)$rawRoomType]->room_type_building_id === $bId) {
                            $matchedRoomType = $roomTypeMapById[(int)$rawRoomType];
                        } else {
                            $cleanRt = $normalize($rawRoomType);
                            $rtKey = $bId . '_' . $cleanRt;
                            if (isset($roomTypeMapByBuildingAndName[$rtKey])) {
                                $matchedRoomType = $roomTypeMapByBuildingAndName[$rtKey];
                            } else {
                                $rtCap = $inferCapacity($rawRoomType);
                                $rtSlug = $this->common_model->CreateSlug($rawRoomType, 'room_type_slug', 'saiyoojyam_room_type');
                                $newRtData = [
                                    'room_type_name'        => $rawRoomType,
                                    'room_type_capacity'    => $rtCap,
                                    'room_type_building_id' => $bId,
                                    'room_type_slug'        => $rtSlug,
                                    'room_type_created_at'  => $now,
                                    'room_type_updated_at'  => $now,
                                ];

                                try {
                                    $newRtId = $this->common_model->InsertData('saiyoojyam_room_type', $newRtData);
                                } catch (\Throwable $rtEx) {
                                    $skippedCount++;
                                    $logs[] = [
                                        'row'     => $rowNum,
                                        'status'  => 'skipped',
                                        'message' => "Row $rowNum: Failed to create Room Type '{$rawRoomType}' for '{$name}': " . $rtEx->getMessage()
                                    ];
                                    continue;
                                }

                                if ($newRtId && is_numeric($newRtId)) {
                                    $matchedRoomType = (object)[
                                        'room_type_id'          => (int)$newRtId,
                                        'room_type_name'        => $rawRoomType,
                                        'room_type_capacity'    => $rtCap,
                                        'room_type_building_id' => $bId,
                                        'room_type_slug'        => $rtSlug,
                                    ];
                                    $roomTypeMapById[(int)$newRtId] = $matchedRoomType;
                                    $roomTypeMapByBuildingAndName[$rtKey] = $matchedRoomType;
                                    $roomTypesByBuilding[$bId][] = $matchedRoomType;
                                    $roomTypes[] = $matchedRoomType;
                                    $createdRoomTypesCount++;
                                    $roomTypeCreatedNow = true;
                                }
                            }
                        }
                    } else {
                        if (!empty($roomTypesByBuilding[$bId])) {
                            $matchedRoomType = $roomTypesByBuilding[$bId][0];
                        } else {
                            $defaultRtName = 'Standard';
                            $defaultRtCap = 4;
                            $rtKey = $bId . '_' . $normalize($defaultRtName);
                            if (isset($roomTypeMapByBuildingAndName[$rtKey])) {
                                $matchedRoomType = $roomTypeMapByBuildingAndName[$rtKey];
                            } else {
                                $rtSlug = $this->common_model->CreateSlug($defaultRtName, 'room_type_slug', 'saiyoojyam_room_type');
                                $newRtData = [
                                    'room_type_name'        => $defaultRtName,
                                    'room_type_capacity'    => $defaultRtCap,
                                    'room_type_building_id' => $bId,
                                    'room_type_slug'        => $rtSlug,
                                    'room_type_created_at'  => $now,
                                    'room_type_updated_at'  => $now,
                                ];

                                try {
                                    $newRtId = $this->common_model->InsertData('saiyoojyam_room_type', $newRtData);
                                } catch (\Throwable $rtEx) {
                                    $skippedCount++;
                                    $logs[] = [
                                        'row'     => $rowNum,
                                        'status'  => 'skipped',
                                        'message' => "Row $rowNum: Failed to create default Room Type for '{$name}': " . $rtEx->getMessage()
                                    ];
                                    continue;
                                }

                                if ($newRtId && is_numeric($newRtId)) {
                                    $matchedRoomType = (object)[
                                        'room_type_id'          => (int)$newRtId,
                                        'room_type_name'        => $defaultRtName,
                                        'room_type_capacity'    => $defaultRtCap,
                                        'room_type_building_id' => $bId,
                                        'room_type_slug'        => $rtSlug,
                                    ];
                                    $roomTypeMapById[(int)$newRtId] = $matchedRoomType;
                                    $roomTypeMapByBuildingAndName[$rtKey] = $matchedRoomType;
                                    $roomTypesByBuilding[$bId][] = $matchedRoomType;
                                    $roomTypes[] = $matchedRoomType;
                                    $createdRoomTypesCount++;
                                    $roomTypeCreatedNow = true;
                                }
                            }
                        }
                    }

                    if (!$matchedRoomType) {
                        $skippedCount++;
                        $logs[] = [
                            'row'     => $rowNum,
                            'status'  => 'skipped',
                            'message' => "Row $rowNum: Could not resolve or create Room Type for room '{$rawRoom}' in '{$matchedBuilding->building_name}'."
                        ];
                        continue;
                    }

                    $newRoomTypeId = (int)$matchedRoomType->room_type_id;
                    $newRoomCap = !empty($matchedRoomType->room_type_capacity) ? max(1, (int)$matchedRoomType->room_type_capacity) : 4;
                    $roomSlug = $this->common_model->CreateSlug($rawRoom, 'rooms_slug', 'saiyoojyam_rooms');

                    $newRoomData = [
                        'rooms_building'         => $bId,
                        'rooms_type'             => $newRoomTypeId,
                        'rooms_name'             => $rawRoom,
                        'rooms_capacity'         => $newRoomCap,
                        'rooms_ac_type'          => '',
                        'rooms_description'      => '',
                        'rooms_features'         => '',
                        'rooms_image'            => '',
                        'rooms_slug'             => $roomSlug,
                        'rooms_meta_title'       => '',
                        'rooms_meta_description' => '',
                        'rooms_meta_keyword'     => '',
                        'rooms_status'           => 'available',
                        'rooms_created_at'       => $now,
                        'rooms_updated_at'       => $now,
                    ];

                    try {
                        $newRoomId = $this->common_model->InsertData('saiyoojyam_rooms', $newRoomData);
                    } catch (\Throwable $rEx) {
                        $skippedCount++;
                        $logs[] = [
                            'row'     => $rowNum,
                            'status'  => 'skipped',
                            'message' => "Row $rowNum: Failed to create Room '{$rawRoom}' for '{$name}': " . $rEx->getMessage()
                        ];
                        continue;
                    }

                    if ($newRoomId && is_numeric($newRoomId)) {
                        $matchedRoom = (object)[
                            'rooms_id'       => (int)$newRoomId,
                            'rooms_building' => $bId,
                            'rooms_type'     => $newRoomTypeId,
                            'rooms_name'     => $rawRoom,
                            'rooms_capacity' => $newRoomCap,
                        ];
                        $roomMapById[(int)$newRoomId] = $matchedRoom;
                        $roomMapByBuildingAndName[$roomKey] = $matchedRoom;
                        $roomMapByName[$cleanRoom] = $matchedRoom;
                        $rooms[] = $matchedRoom;
                        $createdRoomsCount++;
                        $roomCreatedNow = true;
                    }
                }
            }

            if (!$matchedRoom) {
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Room '{$rawRoom}' could not be resolved or created in building '{$matchedBuilding->building_name}' for '{$name}'."
                ];
                continue;
            }

            $roomId = (int)$matchedRoom->rooms_id;
            $roomTypeId = (int)$matchedRoom->rooms_type;

            // C. Check duplicate resident assigned to the SAME room
            $nrKey = $cleanName . '_' . $bId . '_' . $roomId;
            if (isset($seenFileNameAndRoom[$nrKey])) {
                $prevRow = $seenFileNameAndRoom[$nrKey];
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Duplicate in spreadsheet skipped ('{$name}'). Resident already assigned to Room '{$matchedRoom->rooms_name}' in row {$prevRow}."
                ];
                continue;
            }

            if (isset($existingNameAndRoom[$nrKey])) {
                $nrOwner = $existingNameAndRoom[$nrKey];
                if (!$matchedInmate) {
                    if ($updateExisting) {
                        $matchedInmate = $nrOwner;
                    } else {
                        $skippedCount++;
                        $logs[] = [
                            'row'     => $rowNum,
                            'status'  => 'skipped',
                            'message' => "Row $rowNum: Duplicate resident skipped ('{$name}'). Resident is already active in Room '{$matchedRoom->rooms_name}' ({$nrOwner->inmates_uid})."
                        ];
                        continue;
                    }
                } elseif ((int)$nrOwner->inmates_id !== (int)$matchedInmate->inmates_id) {
                    $skippedCount++;
                    $logs[] = [
                        'row'     => $rowNum,
                        'status'  => 'skipped',
                        'message' => "Row $rowNum: Duplicate conflict skipped ('{$name}'). Another resident ({$nrOwner->inmates_uid}) is already active with the same name in Room '{$matchedRoom->rooms_name}'."
                    ];
                    continue;
                }
            }

            // 5. Parse Dates & Duration (preserving existing values when blank during update)
            $checkInDate = $this->parseInmateDate($rawJoinDate);
            if (!$checkInDate) {
                $checkInDate = ($matchedInmate && !empty($matchedInmate->inmates_check_in_date) && $matchedInmate->inmates_check_in_date !== '0000-00-00')
                    ? $matchedInmate->inmates_check_in_date
                    : date('Y-m-d');
            }

            if (!empty($rawDuration)) {
                $durationId = (stripos($rawDuration, 'short') !== false || $rawDuration == '1') ? 1 : 2;
            } else {
                $durationId = $matchedInmate ? (int)($matchedInmate->inmates_duration_of_stay ?: 2) : 2;
            }

            $checkOutDate = '0000-00-00';
            if ($durationId === 1) {
                if (!empty($rawCheckoutDate)) {
                    $coParsed = $this->parseInmateDate($rawCheckoutDate);
                    if ($coParsed && strtotime($coParsed) > strtotime($checkInDate)) {
                        $checkOutDate = $coParsed;
                    }
                } elseif ($matchedInmate && !empty($matchedInmate->inmates_check_out_date) && $matchedInmate->inmates_check_out_date !== '0000-00-00') {
                    $checkOutDate = $matchedInmate->inmates_check_out_date;
                }
            }

            // 6. Capacity check if !ignoreCapacity (for new inserts or room transfers)
            $isRoomChanged = ($matchedInmate && (int)$matchedInmate->inmates_rooms !== $roomId);
            if (!$ignoreCapacity && (!$matchedInmate || $isRoomChanged)) {
                $occupied = $this->common_model->CountOccupiedInRoom($roomId, $checkInDate, $checkOutDate);
                $capacity = (int)$matchedRoom->rooms_capacity;
                if ($capacity > 0 && $occupied >= $capacity) {
                    $skippedCount++;
                    $logs[] = [
                        'row'     => $rowNum,
                        'status'  => 'skipped',
                        'message' => "Row $rowNum: Room '{$matchedRoom->rooms_name}' is currently at full capacity ({$occupied}/{$capacity}). Skipping '{$name}'."
                    ];
                    continue;
                }
            }

            // 7. Resolve Tariff, Admission Fee, Caution Deposit
            $tariff = null;
            foreach ($tariffs as $t) {
                if ((int)$t->tariffs_building === $bId && (int)$t->tariffs_room_types === $roomTypeId) {
                    $tariff = $t;
                    break;
                }
            }
            if (!$tariff) {
                foreach ($tariffs as $t) {
                    if ((int)$t->tariffs_rooms === $roomId) {
                        $tariff = $t;
                        break;
                    }
                }
            }

            $tariffId = $tariff ? (int)$tariff->tariffs_id : 0;
            $admFee   = $tariff ? (float)$tariff->tariffs_admission_fees : 0.00;
            $cautDep  = $tariff ? (float)$tariff->tariffs_caution_deposit : 0.00;

            if ($rawCautionDep !== '') {
                $cleanCaution = preg_replace('/[^0-9.]/', '', $rawCautionDep);
                if ($cleanCaution !== '' && is_numeric($cleanCaution)) {
                    $cautDep = (float)$cleanCaution;
                }
            }

            if ($admFee <= 0 || $cautDep <= 0) {
                if ($admFee <= 0) $admFee = (float)$matchedBuilding->building_admission_fees;
                if ($cautDep <= 0) $cautDep = (float)$matchedBuilding->building_caution_deposit;
            }

            // 8A. Update existing matched inmate (when update_existing is enabled)
            if ($matchedInmate && $updateExisting) {
                $targetId = (int)$matchedInmate->inmates_id;
                $finalAge = ($age !== '') ? $ageInt : (int)($matchedInmate->inmates_age ?? 0);
                $finalPhone = ($phone !== '') ? $phone : trim((string)($matchedInmate->inmates_phone_no ?? ''));
                $finalWhatsapp = ($whatsapp !== '') ? $whatsapp : trim((string)($matchedInmate->inmates_whats_app_number ?? $finalPhone));
                $finalEmail = ($email !== '') ? $email : trim((string)($matchedInmate->inmates_email ?? ''));
                $finalWork = ($work !== '') ? $work : trim((string)($matchedInmate->inmates_place_of_work ?? ''));
                $finalGuardianName = ($guardianName !== '') ? $guardianName : trim((string)($matchedInmate->inmates_guardian_name ?? ''));
                $finalRelation = ($relation !== '') ? $relation : trim((string)($matchedInmate->inmates_relation ?? ''));
                $finalGuardianContact = ($guardianContact !== '') ? $guardianContact : trim((string)($matchedInmate->inmates_guardian_contact ?? ''));
                $finalCautionDep = ($rawCautionDep !== '') ? $cautDep : (float)($matchedInmate->inmates_caution_deposit ?? $cautDep);

                // Verify email does not collide in auth_identities with another active/pending resident
                $userId = (int)($matchedInmate->inmates_user_id ?? 0);
                if (!empty($finalEmail) && $db->tableExists('auth_identities')) {
                    $existingIdentity = $db->table('auth_identities')
                        ->where('type', 'email_password')
                        ->where('LOWER(secret)', strtolower($finalEmail))
                        ->get()
                        ->getRow();

                    if ($existingIdentity && (int)$existingIdentity->user_id !== $userId) {
                        $otherResident = $db->table('saiyoojyam_inmates')
                            ->where('inmates_id !=', $targetId)
                            ->where('inmates_user_id', (int)$existingIdentity->user_id)
                            ->whereIn('inmates_status', ['active', 'pending'])
                            ->get()
                            ->getRow();

                        if ($otherResident) {
                            $skippedCount++;
                            $logs[] = [
                                'row'     => $rowNum,
                                'status'  => 'skipped',
                                'message' => "Row $rowNum: Duplicate conflict skipped ('{$name}'). Email '{$finalEmail}' belongs to another resident ({$otherResident->inmates_uid})."
                            ];
                            continue;
                        }
                    }
                }

                $updateData = [
                    'inmates_name'             => $name,
                    'inmates_age'              => $finalAge,
                    'inmates_building'         => $bId,
                    'inmates_room_type'        => $roomTypeId,
                    'inmates_rooms'            => $roomId,
                    'inmates_check_in_date'    => $checkInDate,
                    'inmates_check_out_date'   => $checkOutDate,
                    'inmates_duration_of_stay' => $durationId,
                    'inmates_phone_no'         => $finalPhone,
                    'inmates_email'            => $finalEmail,
                    'inmates_whats_app_number' => $finalWhatsapp,
                    'inmates_guardian_name'    => $finalGuardianName,
                    'inmates_relation'         => $finalRelation,
                    'inmates_guardian_contact' => $finalGuardianContact,
                    'inmates_place_of_work'    => $finalWork,
                    'inmates_caution_deposit'  => $finalCautionDep,
                ];

                if ($tariffId > 0) {
                    $updateData['inmates_tariffs'] = $tariffId;
                }

                if ($isRoomChanged) {
                    $oldRoomId = (int)$matchedInmate->inmates_rooms;
                    $oldRoomRow = $roomMapById[$oldRoomId] ?? null;
                    $oldTariff = $this->findTariffForRoom(
                        $oldRoomId,
                        $oldRoomRow ? $oldRoomRow->rooms_building : $matchedInmate->inmates_building,
                        $oldRoomRow ? $oldRoomRow->rooms_type : $matchedInmate->inmates_room_type
                    );
                    $newTariff = $this->findTariffForRoom($roomId, $bId, $roomTypeId);

                    try {
                        $this->common_model->InsertData('saiyoojyam_inmate_room_history', [
                            'room_history_inmates_id'       => $targetId,
                            'room_history_old_room'         => $oldRoomId,
                            'room_history_new_room'         => $roomId,
                            'room_history_old_tariff_price' => !empty($oldTariff) ? (float)$oldTariff->tariffs_price : 0,
                            'room_history_new_tariff_price' => !empty($newTariff) ? (float)$newTariff->tariffs_price : 0,
                            'room_history_effective_month'  => date('Y-m'),
                            'room_history_effective_date'   => date('Y-m-d'),
                            'room_history_created_at'       => $now,
                        ]);
                        if (!empty($newTariff)) {
                            $updateData['inmates_tariffs'] = (int)$newTariff->tariffs_id;
                        }
                    } catch (\Throwable $rhEx) {}
                }

                try {
                    $this->common_model->EditData($updateData, ['inmates_id' => $targetId], 'saiyoojyam_inmates');
                } catch (\Throwable $dbEx) {
                    $skippedCount++;
                    $logs[] = [
                        'row'     => $rowNum,
                        'status'  => 'skipped',
                        'message' => "Row $rowNum: Database error while updating '{$name}': " . $dbEx->getMessage()
                    ];
                    continue;
                }

                $oldCheckout = $matchedInmate->inmates_check_out_date ?? null;
                if (!empty($checkOutDate) && $checkOutDate !== $oldCheckout) {
                    try {
                        $this->syncCheckoutExtensionRent($targetId, $oldCheckout, $checkOutDate);
                    } catch (\Throwable $e) {}
                }

                // Sync updated email & name to auth_identities / saiyoojyam_users
                if ($userId <= 0 && !empty($matchedInmate->inmates_email) && $db->tableExists('auth_identities')) {
                    try {
                        $identRow = $db->table('auth_identities')
                            ->where('type', 'email_password')
                            ->where('LOWER(secret)', strtolower($matchedInmate->inmates_email))
                            ->get()
                            ->getRow();
                        if ($identRow) {
                            $userId = (int)$identRow->user_id;
                            $db->table('saiyoojyam_inmates')->where('inmates_id', $targetId)->update(['inmates_user_id' => $userId]);
                        }
                    } catch (\Throwable $e) {}
                }
                if ($userId > 0 && !empty($finalEmail)) {
                    try {
                        if ($db->tableExists('auth_identities')) {
                            $curIdent = $db->table('auth_identities')
                                ->where('user_id', $userId)
                                ->where('type', 'email_password')
                                ->get()
                                ->getRow();
                            if ($curIdent) {
                                $db->table('auth_identities')->where('id', (int)$curIdent->id)->update([
                                    'secret'     => $finalEmail,
                                    'updated_at' => $now,
                                ]);
                            }
                        }
                        if ($db->tableExists('saiyoojyam_users')) {
                            $db->table('saiyoojyam_users')->where('users_id', $userId)->update([
                                'users_email' => $finalEmail,
                                'users_name'  => $name,
                            ]);
                        }
                    } catch (\Throwable $e) {}
                }

                // Customer table sync
                if (!empty($finalEmail) && $db->tableExists("saiyoojyam_customers")) {
                    try {
                        $cust = $db->table("saiyoojyam_customers")->where("customer_email", $finalEmail)->get()->getRow();
                        if ($cust) {
                            $db->table("saiyoojyam_customers")->where("customer_id", $cust->customer_id)->update([
                                "customer_name"  => $name,
                                "customer_phone" => $finalPhone,
                                "updated_at"     => $now,
                            ]);
                        } else {
                            $db->table("saiyoojyam_customers")->insert([
                                "customer_name"  => $name,
                                "customer_email" => $finalEmail,
                                "customer_phone" => $finalPhone,
                                "created_at"     => $now,
                                "updated_at"     => $now,
                            ]);
                        }
                    } catch (\Throwable $e) {}
                }

                // Refresh in-memory & per-file caches so later rows cannot duplicate or collide
                $oldPhone = trim((string)($matchedInmate->inmates_phone_no ?? ''));
                $oldPhoneDigits = preg_replace('/\D/', '', $oldPhone);
                $oldNormPhone10 = (strlen($oldPhoneDigits) >= 10) ? substr($oldPhoneDigits, -10) : $oldPhoneDigits;
                $oldEmailLower = strtolower(trim((string)($matchedInmate->inmates_email ?? '')));
                $oldNameLower = strtolower(preg_replace('/\s+/', ' ', trim((string)($matchedInmate->inmates_name ?? ''))));
                $oldNrKey = $oldNameLower . '_' . (int)$matchedInmate->inmates_building . '_' . (int)$matchedInmate->inmates_rooms;
                $oldNpKey = !empty($oldNormPhone10) ? ($oldNameLower . '_' . $oldNormPhone10) : '';

                if ($oldPhone !== '' && isset($existingPhones[$oldPhone]) && (int)$existingPhones[$oldPhone]->inmates_id === $targetId) unset($existingPhones[$oldPhone]);
                if ($oldNormPhone10 !== '' && isset($existingPhones[$oldNormPhone10]) && (int)$existingPhones[$oldNormPhone10]->inmates_id === $targetId) unset($existingPhones[$oldNormPhone10]);
                if ($oldEmailLower !== '' && isset($existingEmails[$oldEmailLower]) && (int)$existingEmails[$oldEmailLower]->inmates_id === $targetId) unset($existingEmails[$oldEmailLower]);
                if (isset($existingNameAndRoom[$oldNrKey]) && (int)$existingNameAndRoom[$oldNrKey]->inmates_id === $targetId) unset($existingNameAndRoom[$oldNrKey]);
                if ($oldNpKey !== '' && isset($existingNameAndPhone[$oldNpKey]) && (int)$existingNameAndPhone[$oldNpKey]->inmates_id === $targetId) unset($existingNameAndPhone[$oldNpKey]);

                $finalPhoneDigits = preg_replace('/\D/', '', $finalPhone);
                $finalNormPhone10 = (strlen($finalPhoneDigits) >= 10) ? substr($finalPhoneDigits, -10) : $finalPhoneDigits;
                $finalEmailLower = strtolower($finalEmail);
                $finalNpKey = !empty($finalNormPhone10) ? ($cleanName . '_' . $finalNormPhone10) : '';

                if (!empty($matchedInmate->inmates_uid)) {
                    $seenFileUids[strtoupper(trim((string)$matchedInmate->inmates_uid))] = $rowNum;
                }
                if ($rawUid !== '') {
                    $seenFileUids[$rawUid] = $rowNum;
                }
                if (!empty($finalNormPhone10)) {
                    $seenFilePhones[$finalNormPhone10] = $rowNum;
                }
                if (!empty($finalPhone)) {
                    $seenFilePhones[$finalPhone] = $rowNum;
                }
                if (!empty($finalEmailLower)) {
                    $seenFileEmails[$finalEmailLower] = $rowNum;
                }
                $seenFileNameAndRoom[$nrKey] = $rowNum;
                if (!empty($finalNpKey)) {
                    $seenFileNameAndPhone[$finalNpKey] = $rowNum;
                }

                $updatedStub = (object)array_merge((array)$matchedInmate, $updateData, ['inmates_id' => $targetId]);
                if (!empty($updatedStub->inmates_uid)) {
                    $existingByUid[strtoupper(trim((string)$updatedStub->inmates_uid))] = $updatedStub;
                }
                if (!empty($finalNormPhone10)) {
                    $existingPhones[$finalNormPhone10] = $updatedStub;
                }
                if (!empty($finalPhone)) {
                    $existingPhones[$finalPhone] = $updatedStub;
                }
                if (!empty($finalEmailLower)) {
                    $existingEmails[$finalEmailLower] = $updatedStub;
                }
                $existingNameAndRoom[$nrKey] = $updatedStub;
                if (!empty($finalNpKey)) {
                    $existingNameAndPhone[$finalNpKey] = $updatedStub;
                }

                $autoNotes = [];
                if ($buildingCreatedNow) $autoNotes[] = 'New Building created';
                if ($roomTypeCreatedNow) $autoNotes[] = 'New Room Type created';
                if ($roomCreatedNow)     $autoNotes[] = 'New Room created';
                if ($isRoomChanged)      $autoNotes[] = 'Room transferred';
                $autoSuffix = !empty($autoNotes) ? ' [' . implode(', ', $autoNotes) . ']' : '';

                $updatedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'updated',
                    'message' => "Row $rowNum: Resident '{$name}' updated successfully (Ref: {$matchedInmate->inmates_uid}, Room: {$matchedRoom->rooms_name}, {$matchedBuilding->building_name}).{$autoSuffix}"
                ];
                continue;
            }

            // 8B. Insert New Inmate
            $insertData = [
                'inmates_uid'              => '',
                'inmates_name'             => $name,
                'inmates_age'              => $ageInt,
                'inmates_building'         => $bId,
                'inmates_room_type'        => $roomTypeId,
                'inmates_rooms'            => $roomId,
                'inmates_check_in_date'    => $checkInDate,
                'inmates_check_out_date'   => $checkOutDate,
                'inmates_duration_of_stay' => $durationId,
                'inmates_phone_no'         => $phone,
                'inmates_email'            => $email,
                'inmates_whats_app_number' => $whatsapp,
                'inmates_guardian_name'    => $guardianName,
                'inmates_relation'         => $relation,
                'inmates_guardian_contact' => $guardianContact,
                'inmates_id_proof'         => '',
                'inmates_photo'            => '',
                'inmates_place_of_work'    => $work,
                'inmates_tariffs'          => $tariffId,
                'inmates_admission_fee'    => $admFee,
                'inmates_caution_deposit'  => $cautDep,
                'inmates_status'           => 'active',
                'inmates_user_id'          => 0,
                'inmates_approved_at'      => $now,
                'inmates_created_at'       => $now,
            ];

            try {
                $newId = $this->common_model->InsertData('saiyoojyam_inmates', $insertData);
            } catch (\Throwable $dbEx) {
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Database error while saving '{$name}': " . $dbEx->getMessage()
                ];
                continue;
            }

            if ($newId) {
                $uid = new_booking_id($newId, 'IN');
                try {
                    $this->common_model->EditData(['inmates_uid' => $uid], ['inmates_id' => $newId], 'saiyoojyam_inmates');
                } catch (\Throwable $e) {}

                // Customer table sync
                if (!empty($email) && $db->tableExists("saiyoojyam_customers")) {
                    try {
                        $cust = $db->table("saiyoojyam_customers")->where("customer_email", $email)->get()->getRow();
                        if ($cust) {
                            $db->table("saiyoojyam_customers")->where("customer_id", $cust->customer_id)->update([
                                "customer_name"  => $name,
                                "customer_phone" => $phone,
                                "updated_at"     => $now,
                            ]);
                        } else {
                            $db->table("saiyoojyam_customers")->insert([
                                "customer_name"  => $name,
                                "customer_email" => $email,
                                "customer_phone" => $phone,
                                "created_at"     => $now,
                                "updated_at"     => $now,
                            ]);
                        }
                    } catch (\Throwable $e) {}
                }

                // Register into in-memory collections so later rows in the same spreadsheet cannot duplicate this entry
                $seenFileUids[strtoupper($uid)] = $rowNum;
                if (!empty($normPhone10)) {
                    $seenFilePhones[$normPhone10] = $rowNum;
                }
                if (!empty($phone)) {
                    $seenFilePhones[$phone] = $rowNum;
                }
                if (!empty($cleanEmail)) {
                    $seenFileEmails[$cleanEmail] = $rowNum;
                }
                $seenFileNameAndRoom[$nrKey] = $rowNum;
                if (!empty($fileNpKey)) {
                    $seenFileNameAndPhone[$fileNpKey] = $rowNum;
                }

                // Register into database cache so subsequent checks in the loop reflect this newly added resident
                $inmateStub = (object)array_merge($insertData, [
                    'inmates_id'  => (int)$newId,
                    'inmates_uid' => $uid,
                ]);
                $existingByUid[strtoupper($uid)] = $inmateStub;
                if (!empty($normPhone10)) {
                    $existingPhones[$normPhone10] = $inmateStub;
                }
                if (!empty($phone)) {
                    $existingPhones[$phone] = $inmateStub;
                }
                if (!empty($cleanEmail)) {
                    $existingEmails[$cleanEmail] = $inmateStub;
                }
                $existingNameAndRoom[$nrKey] = $inmateStub;
                if (!empty($dbNpKey)) {
                    $existingNameAndPhone[$dbNpKey] = $inmateStub;
                }

                $autoNotes = [];
                if ($buildingCreatedNow) $autoNotes[] = 'New Building created';
                if ($roomTypeCreatedNow) $autoNotes[] = 'New Room Type created';
                if ($roomCreatedNow)     $autoNotes[] = 'New Room created';
                $autoSuffix = !empty($autoNotes) ? ' [' . implode(', ', $autoNotes) . ']' : '';

                $importedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'success',
                    'message' => "Row $rowNum: Resident '{$name}' imported successfully (Ref: {$uid}, Room: {$matchedRoom->rooms_name}, {$matchedBuilding->building_name}).{$autoSuffix}"
                ];
            } else {
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Could not save resident record for '{$name}'."
                ];
            }
        }

        $overallStatus = (($importedCount + $updatedCount) > 0);
        $extraParts = [];
        if ($createdBuildingsCount > 0) $extraParts[] = "{$createdBuildingsCount} building(s) created";
        if ($createdRoomTypesCount > 0) $extraParts[] = "{$createdRoomTypesCount} room type(s) created";
        if ($createdRoomsCount > 0)     $extraParts[] = "{$createdRoomsCount} room(s) created";
        $extraText = !empty($extraParts) ? ' (' . implode(', ', $extraParts) . ')' : '';
        $message = "Import finished: {$importedCount} resident(s) imported, {$updatedCount} updated, {$skippedCount} row(s) skipped{$extraText}.";

        return $this->response->setJSON([
            'status'                   => $overallStatus,
            'message'                  => $message,
            'imported_count'           => $importedCount,
            'updated_count'            => $updatedCount,
            'skipped_count'            => $skippedCount,
            'created_buildings_count'  => $createdBuildingsCount,
            'created_room_types_count' => $createdRoomTypesCount,
            'created_rooms_count'      => $createdRoomsCount,
            'total_rows'               => count($rawRows),
            'logs'                     => $logs
        ]);
    }

    /**
     * Helper to parse flexible date formats
     */
    private function parseInmateDate($raw)
    {
        if (empty($raw)) return null;
        $raw = trim((string)$raw);
        if ($raw === '' || $raw === '0000-00-00') return null;

        // Try Y-m-d
        if (preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $raw)) {
            $ts = strtotime($raw);
            return $ts ? date('Y-m-d', $ts) : null;
        }

        // Try d-m-Y or d/m/Y
        if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{4})$/', $raw, $m)) {
            $d = (int)$m[1];
            $mon = (int)$m[2];
            $y = (int)$m[3];
            if (checkdate($mon, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mon, $d);
            }
        }

        $ts = strtotime($raw);
        return $ts ? date('Y-m-d', $ts) : null;
    }

    /**
     * Helper to parse flexible payment month formats into YYYY-MM-01
     */
    private function parsePaymentMonth($raw): ?string
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if (is_numeric($raw) && (float)$raw > 20000 && (float)$raw < 80000) {
            try {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$raw)->format('Y-m-01');
            } catch (\Throwable $e) {
            }
        }

        $str = trim((string)$raw);
        if ($str === '' || $str === '0000-00-00') {
            return null;
        }

        // YYYY-MM or YYYY/MM
        if (preg_match('/^(\d{4})[\/\-](\d{1,2})$/', $str, $m)) {
            $y = (int)$m[1];
            $mon = (int)$m[2];
            if ($mon >= 1 && $mon <= 12 && $y >= 1990 && $y <= 2100) {
                return sprintf('%04d-%02d-01', $y, $mon);
            }
        }

        // MM-YYYY or MM/YYYY
        if (preg_match('/^(\d{1,2})[\/\-](\d{4})$/', $str, $m)) {
            $mon = (int)$m[1];
            $y = (int)$m[2];
            if ($mon >= 1 && $mon <= 12 && $y >= 1990 && $y <= 2100) {
                return sprintf('%04d-%02d-01', $y, $mon);
            }
        }

        // Full date YYYY-MM-DD or DD-MM-YYYY or DD/MM/YYYY
        $parsedDate = $this->parseInmateDate($str);
        if ($parsedDate !== null) {
            return date('Y-m-01', strtotime($parsedDate));
        }

        // Text month e.g. "Jul-2026", "July 2026", "Jul 26"
        $normalized = preg_replace('/[\-\/]/', ' ', $str);
        foreach (['M Y', 'F Y', 'M y', 'F y'] as $fmt) {
            $dt = \DateTime::createFromFormat('!' . $fmt, $normalized);
            if ($dt instanceof \DateTime) {
                return $dt->format('Y-m-01');
            }
        }

        $ts = strtotime('01 ' . $normalized);
        return $ts ? date('Y-m-01', $ts) : null;
    }

    /**
     * Helper to parse numeric currency / amount strings
     */
    private function parsePaymentNumber($raw): ?float
    {
        if ($raw === null) {
            return null;
        }
        $str = trim((string)$raw);
        if ($str === '') {
            return null;
        }
        $clean = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', $str));
        if ($clean === '' || !is_numeric($clean)) {
            return null;
        }
        return round((float)$clean, 2);
    }

    /**
     * Download Sample Excel Template for Inmate Payment Update
     */
    public function DownloadPaymentSample($id = null)
    {
        $inmateId = (int)$id;
        $inmate = $inmateId > 0
            ? $this->common_model->SingleRow('saiyoojyam_inmates', ['inmates_id' => $inmateId])
            : null;

        $monthlyRent = 0.0;
        $cautionDeposit = 0.0;
        $admissionFee = 0.0;
        $inmateUid = 'IN000001';
        $inmateName = 'Inmate';
        $startMonth = date('Y-m-01');

        if ($inmate) {
            $inmateUid = (string)($inmate->inmates_uid ?: ('IN' . str_pad((string)$inmateId, 6, '0', STR_PAD_LEFT)));
            $inmateName = (string)($inmate->inmates_name ?: 'Inmate');
            $tariff = $this->findTariffForRoom($inmate->inmates_rooms, $inmate->inmates_building, $inmate->inmates_room_type ?? null);
            if (empty($tariff) && !empty($inmate->inmates_tariffs)) {
                $tariff = $this->common_model->SingleRow('saiyoojyam_tariffs', ['tariffs_id' => $inmate->inmates_tariffs]);
            }
            if ($tariff) {
                $monthlyRent = (float)$tariff->tariffs_price;
                $cautionDeposit = (float)($tariff->tariffs_caution_deposit ?? 0);
                $admissionFee = (float)($tariff->tariffs_admission_fees ?? 0);
            }

            $lastPaidMonth = $this->common_model->last_payment_month('saiyoojyam_invoice', $inmateId);
            if (!empty($lastPaidMonth)) {
                $startMonth = date('Y-m-01', strtotime($lastPaidMonth . ' +1 month'));
            } elseif (!empty($inmate->inmates_check_in_date) && $inmate->inmates_check_in_date !== '0000-00-00') {
                $ciDay = (int)date('j', strtotime($inmate->inmates_check_in_date));
                $startMonth = ($ciDay >= 21)
                    ? date('Y-m-01', strtotime('first day of next month', strtotime($inmate->inmates_check_in_date)))
                    : date('Y-m-01', strtotime($inmate->inmates_check_in_date));
            }
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        // Sheet 1: Payment Update Template
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Payment Update Template');

        $headers = [
            'A1' => 'Payment Month *',
            'B1' => 'Paid Date',
            'C1' => 'Total Amount',
            'D1' => 'Paid Amount *',
            'E1' => 'Rent Amount',
            'F1' => 'Caution Deposit Paid',
            'G1' => 'Admission Fee Paid',
            'H1' => 'Reffer ID',
        ];

        foreach ($headers as $cell => $text) {
            $sheet->setCellValue($cell, $text);
            $sheet->getStyle($cell)->getFont()->setBold(true);
            $sheet->getStyle($cell)->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFF1F5F9');
        }

        $existingCount = $inmate ? $this->common_model->checkWhereCount('saiyoojyam_invoice', ['invoice_inmates' => $inmateId]) : 0;
        $today = date('Y-m-d');

        for ($i = 0; $i < 3; $i++) {
            $rowIdx = $i + 2;
            $monthYmd = date('Y-m-01', strtotime($startMonth . " +{$i} month"));
            $rowRent = $monthlyRent > 0 ? $monthlyRent : 6500;
            $rowCaution = ($i === 0 && $existingCount === 0) ? $cautionDeposit : 0;
            $rowAdmission = ($i === 0 && $existingCount === 0) ? $admissionFee : 0;
            $rowTotal = $rowRent + $rowCaution + $rowAdmission;

            $sheet->setCellValueExplicit('A' . $rowIdx, date('M-Y', strtotime($monthYmd)), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('B' . $rowIdx, $today);
            $sheet->setCellValue('C' . $rowIdx, $rowTotal);
            $sheet->setCellValue('D' . $rowIdx, $rowTotal);
            $sheet->setCellValue('E' . $rowIdx, $rowRent);
            $sheet->setCellValue('F' . $rowIdx, $rowCaution);
            $sheet->setCellValue('G' . $rowIdx, $rowAdmission);
            $sheet->setCellValueExplicit('H' . $rowIdx, $inmateUid, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }

        foreach (range('A', 'H') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Sheet 2: Instructions
        $instSheet = $spreadsheet->createSheet();
        $instSheet->setTitle('Instructions');
        $instSheet->setCellValue('A1', 'Field');
        $instSheet->setCellValue('B1', 'Requirement');
        $instSheet->setCellValue('C1', 'Description & Accepted Values');
        foreach (range('A', 'C') as $col) {
            $instSheet->getStyle($col . '1')->getFont()->setBold(true);
            $instSheet->getStyle($col . '1')->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFE2E8F0');
        }

        $instructions = [
            ['Payment Month *', 'Required', 'Accepted formats: Jul-2026, 2026-07, 2026-07-01, 07/2026, or Excel Date.'],
            ['Paid Date', 'Optional', 'Date format: YYYY-MM-DD or DD/MM/YYYY. Defaults to today if blank.'],
            ['Total Amount', 'Optional', 'Total invoice amount. If blank, auto-calculated from monthly rent + caution deposit + admission fee.'],
            ['Paid Amount *', 'Required', 'Amount received for that month. Determines Fully Paid, Partially Paid, or Advance Paid status.'],
            ['Rent Amount', 'Optional', 'Monthly rent portion. If blank, resolved automatically from inmate tariff.'],
            ['Caution Deposit Paid', 'Optional', 'Caution deposit included in payment (if any).'],
            ['Admission Fee Paid', 'Optional', 'Admission fee included in payment (if any).'],
            ['Reffer ID', 'Optional', 'Inmate Reffer ID (e.g. ' . $inmateUid . ' for ' . $inmateName . '). Blank applies to the current inmate.'],
        ];

        $iRow = 2;
        foreach ($instructions as $ins) {
            $instSheet->setCellValue('A' . $iRow, $ins[0]);
            $instSheet->setCellValue('B' . $iRow, $ins[1]);
            $instSheet->setCellValue('C' . $iRow, $ins[2]);
            $iRow++;
        }
        foreach (range('A', 'C') as $col) {
            $instSheet->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        $safeUid = preg_replace('/[^a-zA-Z0-9_\-]/', '', $inmateUid);
        $fileName = 'Payment_Template_' . $safeUid . '_' . date('Ymd_His') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }

    /**
     * Import and update monthly payment records from Excel / CSV for an inmate
     */
    public function ImportPayments($id = null)
    {
        if ($this->request->getMethod() !== 'POST') {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Invalid request method.',
            ]);
        }

        $inmateId = (int)($id ?: $this->request->getPost('inmates_id'));
        if ($inmateId <= 0) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Invalid Inmate ID.',
            ]);
        }

        $inmate = $this->common_model->SingleRow('saiyoojyam_inmates', ['inmates_id' => $inmateId]);
        if (!$inmate) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Inmate record not found.',
            ]);
        }

        $file = $this->request->getFile('excel_file');
        if (!$file || !$file->isValid()) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Please select a valid Excel or CSV file to upload.',
            ]);
        }

        $ext = strtolower($file->getClientExtension());
        if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Invalid file format (' . $ext . '). Supported formats: .xlsx, .xls, .csv',
            ]);
        }

        $overwriteExisting = ($this->request->getPost('overwrite_existing') == '1');

        $normalize = static function ($value): string {
            return strtolower(preg_replace('/\s+/', ' ', trim((string)$value)));
        };

        $defaultColMap = [
            'payment_month'   => 0,
            'paid_date'       => 1,
            'total_amount'    => 2,
            'paid_amount'     => 3,
            'rent_amount'     => 4,
            'caution_deposit' => 5,
            'admission_fee'   => 6,
            'reffer_id'       => 7,
        ];

        $detectHeadersInRow = static function (array $row) use ($defaultColMap, $normalize): array {
            $map = array_fill_keys(array_keys($defaultColMap), null);
            $matchedCount = 0;

            foreach ($row as $cIdx => $cVal) {
                $colName = $normalize($cVal);
                if ($colName === '') continue;

                if (str_contains($colName, 'payment month') || str_contains($colName, 'billing month') || $colName === 'month' || $colName === 'month *') {
                    $map['payment_month'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'paid date') || str_contains($colName, 'payment date') || $colName === 'date') {
                    $map['paid_date'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'paid amount') || $colName === 'paid' || $colName === 'paid *' || str_contains($colName, 'received')) {
                    $map['paid_amount'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'total amount') || $colName === 'total') {
                    $map['total_amount'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'rent')) {
                    $map['rent_amount'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'caution') || str_contains($colName, 'deposit')) {
                    $map['caution_deposit'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'admission')) {
                    $map['admission_fee'] = $cIdx;
                    $matchedCount++;
                } elseif (str_contains($colName, 'reffer') || str_contains($colName, 'refer') || str_contains($colName, 'ref id') || str_contains($colName, 'uid')) {
                    $map['reffer_id'] = $cIdx;
                    $matchedCount++;
                }
            }

            return ['map' => $map, 'count' => $matchedCount];
        };

        $readSheetRows = static function (\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, ?int $maxRows = null): array {
            $highestRow = $sheet->getHighestDataRow();
            if ($maxRows !== null) {
                $highestRow = min($highestRow, $maxRows);
            }
            $highestColumn = $sheet->getHighestDataColumn();
            $highestColumnIndex = min(50, \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn));

            $rows = [];
            for ($row = 1; $row <= $highestRow; $row++) {
                $rowData = [];
                for ($col = 1; $col <= $highestColumnIndex; $col++) {
                    $cell = $sheet->getCell([$col, $row]);
                    $val = $cell->getValue();

                    if (\PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($cell)) {
                        try {
                            $dateObj = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($val);
                            $val = $dateObj->format('Y-m-d');
                        } catch (\Throwable $e) {
                        }
                    }
                    $rowData[] = $val;
                }
                $rows[] = $rowData;
            }
            return $rows;
        };

        $tempPath = $file->getTempName();
        $rawRows = [];

        try {
            if ($ext === 'csv') {
                $handle = fopen($tempPath, 'r');
                if ($handle !== false) {
                    $bom = fread($handle, 3);
                    if ($bom !== "\xEF\xBB\xBF") {
                        rewind($handle);
                    }
                    while (($data = fgetcsv($handle, 2000, ',')) !== false) {
                        $rawRows[] = $data;
                    }
                    fclose($handle);
                }
            } else {
                $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($tempPath);
                $reader->setReadDataOnly(false);
                $spreadsheet = $reader->load($tempPath);

                $activeIndex = $spreadsheet->getActiveSheetIndex();
                $selectedSheet = $spreadsheet->getActiveSheet();
                $bestScore = -1;

                foreach ($spreadsheet->getAllSheets() as $sIdx => $candidateSheet) {
                    $titleLower = strtolower(trim($candidateSheet->getTitle()));
                    if (str_contains($titleLower, 'reference') || str_contains($titleLower, 'instruction')) {
                        continue;
                    }
                    $previewRows = $readSheetRows($candidateSheet, 5);
                    if (empty($previewRows)) continue;

                    $sheetBestCount = 0;
                    foreach ($previewRows as $pRow) {
                        $det = $detectHeadersInRow($pRow);
                        if ($det['count'] > $sheetBestCount) {
                            $sheetBestCount = $det['count'];
                        }
                    }

                    if ($sheetBestCount > $bestScore || ($sheetBestCount === $bestScore && $sIdx === $activeIndex)) {
                        $bestScore = $sheetBestCount;
                        $selectedSheet = $candidateSheet;
                    }
                }

                $rawRows = $readSheetRows($selectedSheet);
            }
        } catch (\Throwable $e) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Failed to read spreadsheet: ' . $e->getMessage(),
            ]);
        }

        if (empty($rawRows)) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'The uploaded file is empty.',
            ]);
        }

        // Detect header row within first 5 rows
        $colMap = $defaultColMap;
        $headerRowIndex = -1;
        $bestMatchCount = 0;
        for ($rIdx = 0; $rIdx < min(5, count($rawRows)); $rIdx++) {
            $det = $detectHeadersInRow($rawRows[$rIdx]);
            if ($det['count'] > $bestMatchCount) {
                $bestMatchCount = $det['count'];
                $headerRowIndex = $rIdx;
                $colMap = $det['map'];
            }
        }

        if ($headerRowIndex >= 0 && $bestMatchCount >= 2) {
            $rawRows = array_slice($rawRows, $headerRowIndex + 1);
        } else {
            // Fall back to default positional template columns if no clear header matched
            $firstRow = $rawRows[0];
            $firstCell = $normalize($firstRow[0] ?? '');
            if (str_contains($firstCell, 'month')) {
                array_shift($rawRows);
            }
        }

        if (empty($rawRows)) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'No payment data rows found in the uploaded file.',
            ]);
        }

        $baseTariff = $this->findTariffForRoom($inmate->inmates_rooms, $inmate->inmates_building, $inmate->inmates_room_type ?? null);
        if (empty($baseTariff) && !empty($inmate->inmates_tariffs)) {
            $baseTariff = $this->common_model->SingleRow('saiyoojyam_tariffs', ['tariffs_id' => $inmate->inmates_tariffs]);
        }

        $db = \Config\Database::connect();
        $importedCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;
        $logs = [];

        $getVal = static function (array $row, ?int $idx): string {
            if ($idx === null || !array_key_exists($idx, $row)) return '';
            return trim((string)$row[$idx]);
        };

        $rowOffset = ($headerRowIndex >= 0 ? $headerRowIndex + 2 : 1);

        foreach ($rawRows as $idx => $row) {
            $rowNum = $idx + $rowOffset;

            // Skip completely blank rows
            $nonEmpty = array_filter($row, static function ($v) {
                return trim((string)$v) !== '';
            });
            if (empty($nonEmpty)) {
                continue;
            }

            $rawReffer = $getVal($row, $colMap['reffer_id']);
            if ($rawReffer !== '' && !empty($inmate->inmates_uid) && strcasecmp($rawReffer, (string)$inmate->inmates_uid) !== 0) {
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row {$rowNum}: Skipped — Reffer ID '{$rawReffer}' does not match {$inmate->inmates_uid}.",
                ];
                continue;
            }

            $rawMonth = $getVal($row, $colMap['payment_month']);
            $paymentMonth = $this->parsePaymentMonth($rawMonth);
            if ($paymentMonth === null) {
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row {$rowNum}: Skipped — Invalid or missing Payment Month ('{$rawMonth}').",
                ];
                continue;
            }

            $paidAmount = $this->parsePaymentNumber($getVal($row, $colMap['paid_amount']));
            if ($paidAmount === null || $paidAmount <= 0) {
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row {$rowNum} (" . date('M-Y', strtotime($paymentMonth)) . "): Skipped — Paid Amount must be greater than 0.",
                ];
                continue;
            }

            $rawPaidDate = $getVal($row, $colMap['paid_date']);
            $paidDate = $this->parseInmateDate($rawPaidDate) ?: date('Y-m-d');

            $rentAmount = $this->parsePaymentNumber($getVal($row, $colMap['rent_amount']));
            $totalAmount = $this->parsePaymentNumber($getVal($row, $colMap['total_amount']));
            $cautionPaid = $this->parsePaymentNumber($getVal($row, $colMap['caution_deposit'])) ?? 0.0;
            $admissionPaid = $this->parsePaymentNumber($getVal($row, $colMap['admission_fee'])) ?? 0.0;

            if ($rentAmount === null || $rentAmount < 0) {
                $effectiveTariff = $this->getEffectiveTariff($inmateId, $paymentMonth);
                $basePrice = !empty($effectiveTariff)
                    ? $this->getApplicableRent($effectiveTariff->tariffs_id, $paymentMonth, $effectiveTariff->tariffs_price)
                    : (!empty($baseTariff) ? (float)$baseTariff->tariffs_price : 0.0);

                if ($basePrice > 0) {
                    $calcRent = $this->getSplitMonthRent($inmateId, $paymentMonth, $basePrice);
                    $calcRent = $this->getVacatingRent($calcRent, $paymentMonth, $inmate->inmates_check_out_date, $inmate->inmates_check_in_date);
                    $rentAmount = round((float)$calcRent, 2);
                } elseif ($totalAmount !== null && $totalAmount > 0) {
                    $rentAmount = max(0.0, round($totalAmount - $cautionPaid - $admissionPaid, 2));
                } else {
                    $rentAmount = $paidAmount;
                }
            }

            if ($totalAmount === null || $totalAmount <= 0) {
                $totalAmount = round($rentAmount + $cautionPaid + $admissionPaid, 2);
            }

            $monthLabel = date('M-Y', strtotime($paymentMonth));
            $existing = $db->table('saiyoojyam_invoice')
                ->where('invoice_inmates', $inmateId)
                ->where('invoice_payment_month', $paymentMonth)
                ->get()
                ->getRow();

            if ($existing && !$overwriteExisting) {
                if ((int)$existing->invoice_status === 2 && (float)$existing->invoice_balance > 0) {
                    $newPaidTotal = round((float)$existing->invoice_paid_amount + $paidAmount, 2);
                    $existingTotal = round((float)$existing->invoice_total, 2);
                    $diff = round($newPaidTotal - $existingTotal, 2);

                    if ($diff < -0.009) {
                        $newStatus = 2;
                        $newBalance = round($existingTotal - $newPaidTotal, 2);
                        $newAdvance = 0.00;
                    } elseif ($diff > 0.009) {
                        $newStatus = 3;
                        $newBalance = 0.00;
                        $newAdvance = round($newPaidTotal - $existingTotal, 2);
                    } else {
                        $newStatus = 1;
                        $newBalance = 0.00;
                        $newAdvance = 0.00;
                    }

                    $this->common_model->InsertData('saiyoojyam_invoice_history', [
                        'history_invoice_id'  => (int)$existing->invoice_id,
                        'history_paid_date'   => $paidDate,
                        'history_paid_amount' => $paidAmount,
                    ]);

                    $this->common_model->EditData([
                        'invoice_paid_amount' => $newPaidTotal,
                        'invoice_balance'     => $newBalance,
                        'invoice_advance'     => $newAdvance,
                        'invoice_status'      => $newStatus,
                        'invoice_paid_date'   => $paidDate,
                    ], ['invoice_id' => (int)$existing->invoice_id], 'saiyoojyam_invoice');

                    $updatedCount++;
                    $logs[] = [
                        'row'     => $rowNum,
                        'status'  => 'success',
                        'message' => "Row {$rowNum} ({$monthLabel}): Added balance payment of ₹" . number_format($paidAmount, 2) . " (Total paid: ₹" . number_format($newPaidTotal, 2) . ").",
                    ];
                } else {
                    $skippedCount++;
                    $logs[] = [
                        'row'     => $rowNum,
                        'status'  => 'skipped',
                        'message' => "Row {$rowNum} ({$monthLabel}): Skipped — Payment already exists (enable 'Overwrite Existing Month' to replace).",
                    ];
                }
                continue;
            }

            $diff = round($paidAmount - $totalAmount, 2);
            if ($diff < -0.009) {
                $status  = 2;
                $balance = round($totalAmount - $paidAmount, 2);
                $advance = 0.00;
            } elseif ($diff > 0.009) {
                $status  = 3;
                $balance = 0.00;
                $advance = round($paidAmount - $totalAmount, 2);
            } else {
                $status  = 1;
                $balance = 0.00;
                $advance = 0.00;
            }

            $invoicePayload = [
                'invoice_rent'          => $rentAmount,
                'invoice_total'         => $totalAmount,
                'invoice_paid_amount'   => $paidAmount,
                'invoice_balance'       => $balance,
                'invoice_advance'       => $advance,
                'invoice_inmates'       => $inmateId,
                'invoice_paid_date'     => $paidDate,
                'invoice_payment_month' => $paymentMonth,
                'invoice_status'        => $status,
            ];

            if ($existing) {
                $this->common_model->EditData($invoicePayload, ['invoice_id' => (int)$existing->invoice_id], 'saiyoojyam_invoice');
                $db->table('saiyoojyam_invoice_history')->where('history_invoice_id', (int)$existing->invoice_id)->delete();
                if ($status === 2) {
                    $this->common_model->InsertData('saiyoojyam_invoice_history', [
                        'history_invoice_id'  => (int)$existing->invoice_id,
                        'history_paid_date'   => $paidDate,
                        'history_paid_amount' => $paidAmount,
                    ]);
                }
                $updatedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'success',
                    'message' => "Row {$rowNum} ({$monthLabel}): Payment overwritten — Total ₹" . number_format($totalAmount, 2) . ", Paid ₹" . number_format($paidAmount, 2) . ".",
                ];
            } else {
                $newInvoiceId = $this->common_model->InsertData('saiyoojyam_invoice', $invoicePayload);
                if ($status === 2 && $newInvoiceId) {
                    $this->common_model->InsertData('saiyoojyam_invoice_history', [
                        'history_invoice_id'  => (int)$newInvoiceId,
                        'history_paid_date'   => $paidDate,
                        'history_paid_amount' => $paidAmount,
                    ]);
                }
                $importedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'success',
                    'message' => "Row {$rowNum} ({$monthLabel}): Payment added — Total ₹" . number_format($totalAmount, 2) . ", Paid ₹" . number_format($paidAmount, 2) . ".",
                ];
            }

            if ($cautionPaid > 0 || $admissionPaid > 0) {
                $inmateFeeUpdate = [];
                if ($cautionPaid > 0) {
                    $inmateFeeUpdate['inmates_caution_deposit'] = $cautionPaid;
                }
                if ($admissionPaid > 0) {
                    $inmateFeeUpdate['inmates_admission_fee'] = $admissionPaid;
                }
                if (!empty($inmateFeeUpdate)) {
                    $this->common_model->EditData($inmateFeeUpdate, ['inmates_id' => $inmateId], 'saiyoojyam_inmates');
                }
            }
        }

        $totalApplied = $importedCount + $updatedCount;
        return $this->response->setJSON([
            'status'         => ($totalApplied > 0),
            'message'        => "Payment import finished: {$importedCount} added, {$updatedCount} updated, {$skippedCount} skipped.",
            'imported_count' => $importedCount,
            'updated_count'  => $updatedCount,
            'skipped_count'  => $skippedCount,
            'logs'           => $logs,
        ]);
    }
}
