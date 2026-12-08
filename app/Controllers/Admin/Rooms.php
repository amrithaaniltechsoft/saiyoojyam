<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

use CodeIgniter\Images\Image;

class Rooms extends BaseController
{
    public function index(){

        $building  = $this->request->getGet('building') ?? '';
        $room_type = $this->request->getGet('room_type') ?? '';
        $room      = $this->request->getGet('room') ?? '';

        $db = \Config\Database::connect();
        $builder = $db->table('saiyoojyam_rooms r');
        $builder->select('r.*, b.building_name, rt.room_type_name, rt.room_type_capacity');
        $builder->join('saiyoojyam_building b', 'b.building_id = r.rooms_building', 'left');
        $builder->join('saiyoojyam_room_type rt', 'rt.room_type_id = r.rooms_type', 'left');

        // Multi-select or single-select support for Building
        if (!empty($building)) {
            if (is_array($building)) {
                $bIds = array_values(array_filter($building));
                if (!empty($bIds)) {
                    $builder->whereIn('r.rooms_building', $bIds);
                }
            } else {
                $builder->where('r.rooms_building', $building);
            }
        }

        // Multi-select or single-select support for Room Type
        if (!empty($room_type)) {
            if (is_array($room_type)) {
                $rtIds = array_values(array_filter($room_type));
                if (!empty($rtIds)) {
                    $builder->whereIn('r.rooms_type', $rtIds);
                }
            } else {
                $builder->where('r.rooms_type', $room_type);
            }
        }

        // Multi-select or single-select support for Room
        if (!empty($room)) {
            if (is_array($room)) {
                $rIds = array_values(array_filter($room));
                if (!empty($rIds)) {
                    $builder->whereIn('r.rooms_id', $rIds);
                }
            } else {
                $builder->where('r.rooms_id', $room);
            }
        }

        $builder->orderBy('r.rooms_id', 'DESC');
        $data['pagedata'] = $builder->get()->getResult();

        $data['buildings'] = $this->common_model->FetchAllOrder('saiyoojyam_building', 'building_name', 'ASC');

        // All room types for building lookup in table, and filtered room types for the dropdown
        $data['room_types'] = $this->common_model->FetchAll('saiyoojyam_room_type');

        if (!empty($building)) {
            if (is_array($building)) {
                $bIds = array_values(array_filter($building));
                if (!empty($bIds)) {
                    $data['dropdown_room_types'] = $db->table('saiyoojyam_room_type')
                        ->whereIn('room_type_building_id', $bIds)
                        ->orderBy('room_type_name', 'ASC')
                        ->get()
                        ->getResult();
                } else {
                    $data['dropdown_room_types'] = $this->common_model->FetchAllOrder('saiyoojyam_room_type', 'room_type_name', 'ASC');
                }
            } else {
                $data['dropdown_room_types'] = $this->common_model->FetchWhereOrderby('saiyoojyam_room_type', array('room_type_building_id' => $building), 'room_type_name', 'ASC');
            }
        } else {
            $data['dropdown_room_types'] = $this->common_model->FetchAllOrder('saiyoojyam_room_type', 'room_type_name', 'ASC');
        }

        $roomBuilder = $db->table('saiyoojyam_rooms');
        if (!empty($building)) {
            if (is_array($building)) {
                $bIds = array_values(array_filter($building));
                if (!empty($bIds)) {
                    $roomBuilder->whereIn('rooms_building', $bIds);
                }
            } else {
                $roomBuilder->where('rooms_building', $building);
            }
        }
        if (!empty($room_type)) {
            if (is_array($room_type)) {
                $rtIds = array_values(array_filter($room_type));
                if (!empty($rtIds)) {
                    $roomBuilder->whereIn('rooms_type', $rtIds);
                }
            } else {
                $roomBuilder->where('rooms_type', $room_type);
            }
        }

        $roomBuilder->orderBy('rooms_name', 'ASC');
        $data['dropdown_rooms'] = $roomBuilder->get()->getResult();

        $data['selected_building']  = $building;
        $data['selected_room_type'] = $room_type;
        $data['selected_room']      = $room;

        return view('admin/view_rooms', $data);
    }


    public function Available(){
        $selected_date = $this->request->getGet('date');
        if(empty($selected_date)){
            $selected_date = date('Y-m-d');
        }

        $rooms = $this->common_model->FetchAllOrder('saiyoojyam_rooms','rooms_id','DESC');
        $buildings = $this->common_model->FetchAll('saiyoojyam_building');
        $room_types = $this->common_model->FetchAll('saiyoojyam_room_type');

        $available_rooms = [];

        foreach ($rooms as $room) {
            $occupied_count = $this->common_model->fetchAvaliableRooms($room->rooms_id, $selected_date);
            
            $building_name = '';
            foreach($buildings as $build){
                if($build->building_id == $room->rooms_building){
                    $building_name = $build->building_name;
                    break;
                }
            }

            $room_type_name = '';
            $room_capacity = $room->rooms_capacity;
            foreach($room_types as $rtype){
                if($rtype->room_type_id == $room->rooms_type){
                    $room_type_name = $rtype->room_type_name;
                    if (!empty($rtype->room_type_capacity)) {
                        $room_capacity = (int) $rtype->room_type_capacity;
                    }
                    break;
                }
            }

            $avail_count = max(0, $room_capacity - $occupied_count);

            $available_rooms[] = [
                'room_id'        => $room->rooms_id,
                'room_name'      => $room->rooms_name,
                'building_name'  => $building_name,
                'room_type_name' => $room_type_name,
                'capacity'       => $room_capacity,
                'occupied'       => $occupied_count,
                'available'      => $avail_count,
                'status'         => $avail_count > 0 ? 'Available' : 'Full'
            ];
        }

        $data['pagedata'] = $available_rooms;
        $data['selected_date'] = $selected_date;

        return view('admin/view_available_rooms', $data);
    }


   

    public function Add(){

        $data['building'] = $this->common_model->FetchAllOrder('saiyoojyam_building','building_id','DESC');

        $data['room_types'] = $this->common_model->FetchAllOrder('saiyoojyam_room_type','room_type_id','DESC');

        if ($this->request->getMethod() === 'POST') {

            $room_avaliable = $this->common_model->FetchWhere('saiyoojyam_rooms',array('rooms_name' => $this->request->getPost('rooms_name')));

            if(!empty($room_avaliable)){

                $response['status'] = "false";

                $response['msg'] = "This room already exists. Please choose a different name";

            }else{


                $insert_data = $this->request->getPost();

                // Capacity comes from selected Room Type
                if (!empty($insert_data['rooms_type'])) {
                    $selectedRoomType = $this->common_model->SingleRow('saiyoojyam_room_type', array('room_type_id' => $insert_data['rooms_type']));
                    if ($selectedRoomType && !empty($selectedRoomType->room_type_capacity)) {
                        $insert_data['rooms_capacity'] = (int) $selectedRoomType->room_type_capacity;
                    }
                }

                $insert_data['rooms_slug'] = $this->common_model->CreateSlug($insert_data['rooms_name'],'rooms_name','saiyoojyam_rooms');

                $insert_data['rooms_created_at'] = date('Y-m-d'); 

                $insert_data['rooms_ac_type'] =  "";

                $id = $this->common_model->InsertData('saiyoojyam_rooms',$insert_data);

                $response['status'] = "true";

                $response['msg'] = "Data Added Successfully";

            }

            echo json_encode($response);

            return;

        }

        return view('admin/add_rooms',$data);


    }

    public function Edit($id){
        
        $data['rooms'] = $this->common_model->SingleRow('saiyoojyam_rooms',array('rooms_id' => $id)); 

        $data['building'] = $this->common_model->FetchAllOrder('saiyoojyam_building','building_id','DESC');

        $data['room_types'] = $this->common_model->FetchWhere('saiyoojyam_room_type',array('room_type_building_id' => $data['rooms']->rooms_building));

        if($this->request->getMethod() === 'POST'){

            $update_data = $this->request->getPost();

            //$room_avaliable = $this->common_model->CheckDataWhere('saiyoojyam_rooms',array('rooms_name' => $this->request->getPost('rooms_name')));

            $room_avaliable = $this->common_model->CheckDataWhere('saiyoojyam_rooms','rooms_name',$this->request->getPost('rooms_name'),$data['rooms']->rooms_id,'rooms_id');

            if(!empty($room_avaliable)){

                $flashdata = array(

                    'type' => 'error',
                    'msg'  => 'This room already exists. Please choose a different name',
                );
    
                $this->session->setFlashdata('alert',$flashdata);

            }else{

                if($data['rooms']->rooms_slug==$this->request->getPost('rooms_name'))
                {
                    $slug = $data['rooms']->rooms_slug;
                }
                else
                {
                
                    $slug = $this->common_model->CreateSlug($update_data['rooms_name'],'rooms_name','saiyoojyam_rooms');

                }

                $update_data['rooms_slug'] = $slug;

                // Capacity comes from selected Room Type
                if (!empty($update_data['rooms_type'])) {
                    $selectedRoomType = $this->common_model->SingleRow('saiyoojyam_room_type', array('room_type_id' => $update_data['rooms_type']));
                    if ($selectedRoomType && !empty($selectedRoomType->room_type_capacity)) {
                        $update_data['rooms_capacity'] = (int) $selectedRoomType->room_type_capacity;
                    }
                }

                // Check active inmates in this room before reducing capacity
                $db = \Config\Database::connect();
                $activeInmateCount = $db->table('saiyoojyam_inmates')
                    ->where('inmates_rooms', (int)$id)
                    ->whereNotIn('inmates_status', ['checked_out', 'checkout', 'rejected', 'cancelled', 'inactive'])
                    ->countAllResults();

                $targetCapacity = (int)($update_data['rooms_capacity'] ?? $data['rooms']->rooms_capacity ?? 1);
                if ($activeInmateCount > $targetCapacity) {
                    $flashdata = array(
                        'type' => 'error',
                        'msg'  => "Cannot change to this Room Type (Capacity {$targetCapacity}): Room '{$data['rooms']->rooms_name}' currently has {$activeInmateCount} active inmates. Please reallocate or check out inmates first.",
                    );
                    $this->session->setFlashdata('alert', $flashdata);
                    return redirect()->to(site_url('Admin/Rooms/Edit/' . $id));
                }

                $update_data['rooms_updated_at'] = date('Y-m-d'); 

                $update_data['rooms_ac_type'] = "";

                $this->common_model->EditData($update_data,array('rooms_id' => $id),'saiyoojyam_rooms');

                $flashdata = array(
                    'type' => 'success',
                    'msg'  => 'Data Updated Successfully',
                );
    
                $this->session->setFlashdata('alert',$flashdata);


            }

            return redirect()->to(site_url('Admin/Rooms/Edit/'.$id));


        }

        return view('admin/edit_rooms',$data);
    }


    public function Delete($id){

        $db = \Config\Database::connect();
        $inmates = $db->table('saiyoojyam_inmates')->where('inmates_rooms', (int)$id)->get()->getResult();

        if(empty($inmates)){

            $this->common_model->DeleteData('saiyoojyam_rooms',array('rooms_id' => $id));

            $flashdata = array(
                'type' => 'success',
                'msg'  => 'Room Deleted Successfully',
            );

        }else{

            $flashdata = array(
                'type' => 'error',
                'msg'  => 'Cannot delete: Room is currently assigned to inmate(s)',
            );
        }


        $this->session->setFlashdata('alert',$flashdata);

        return redirect()->to(site_url().'Admin/Rooms');


    }


    public function WebRoom(){

        $joins = array(
            array(
                'table' => 'saiyoojyam_building',
                'pk'    => 'building_id',
                'fk'    => 'rooms_building',
            ),
            array(
                'table' => 'saiyoojyam_room_type',
                'pk'    => 'room_type_id',
                'fk'    => 'rooms_type',
            ),
           
            

        );
        
        $data['pagedata'] = $this->common_model->FetchJoins('saiyoojyam_rooms','rooms_id','DESC',$joins);

        return view('admin/view_web_rooms',$data);

    }


    public function EditWeb($id){

        $joins = array(
            array(
                'table' => 'saiyoojyam_building',
                'pk'    => 'building_id',
                'fk'    => 'rooms_building',
            ),
            array(
                'table' => 'saiyoojyam_room_type',
                'pk'    => 'room_type_id',
                'fk'    => 'rooms_type',
            ),
         
        );

        $data['rooms'] = $this->common_model->SingleRowJoin('saiyoojyam_rooms',array('rooms_id' => $id),$joins); 

        $data['features'] = $this->common_model->FetchAllOrder('saiyoojyam_room_feature','feature_id','DESC');

        $data['more_image'] = $this->common_model->FetchWhere('saiyoojyam_more_image',array('more_image_room_id	' => $data['rooms']->rooms_id ));

        if($this->request->getMethod() === 'POST'){

            $photo = $this->request->getFile('rooms_image');
            $photoName = $data['rooms']->rooms_image; 

            //print_r($photoName ); exit();

            $uploadPath = FCPATH . 'uploads/rooms/';
            $thumbPath = FCPATH . 'uploads/rooms/thumbs/';
            
            
            
            if (!is_dir($uploadPath)) {
                mkdir($uploadPath, 0777, true);
            }

            if (!is_dir($thumbPath)) {
                mkdir($thumbPath, 0777, true);
            }

            if ($photo && $photo->isValid() && !$photo->hasMoved()) {
                // Delete old files
                if (!empty($data['rooms']->rooms_image)) {
                    @unlink($uploadPath . $data['rooms']->rooms_image);
                    @unlink($thumbPath . $data['rooms']->rooms_image);
                }

                // Upload new file
                $photoName = $photo->getRandomName();
                $photo->move($uploadPath, $photoName);

                // Create thumbnail
                \Config\Services::image()
                    ->withFile($uploadPath . $photoName)
                    ->fit(300, 200, 'center')
                    ->save($thumbPath . $photoName);
            }
            
            if(!empty($this->request->getPost('checkbox'))){

                $checked_data = $this->request->getPost('checkbox');
                $checked_data = implode(',',$checked_data);

            }else{
                
                $checked_data ="";

            }
            

            // Update data
            $data = [
                'rooms_description'      => $this->request->getPost('rooms_description'),
                'rooms_meta_title'       => $this->request->getPost('rooms_meta_title'),
                'rooms_meta_description' => $this->request->getPost('rooms_meta_description'),
                'rooms_meta_keyword'     => $this->request->getPost('rooms_meta_keyword'),
                'rooms_features'         => $checked_data,
                'rooms_image'            => $photoName,
                
            ];

            $this->common_model->EditData($data,array('rooms_id' => $id),'saiyoojyam_rooms');


            /**/
            if (!empty($_FILES["document_more"]["name"])) {
                $count = count($_FILES["document_more"]["name"]);
                for ($i = 0; $i < $count; $i++) {
                    if (!empty($_FILES["document_more"]["name"][$i])) {
                        $originalName = $_FILES["document_more"]["name"][$i];
                        $tmpName = $_FILES["document_more"]["tmp_name"][$i];

                        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
                        $gallery = 'productmore_' . time() . '_' . $i . '.' . $ext;

                        $uploadDir = ROOTPATH . 'public/uploads/Rooms';
                        $thumbDir  = ROOTPATH . 'public/uploads/Rooms/thumbs';

                        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                        if (!is_dir($thumbDir)) mkdir($thumbDir, 0755, true);

                        $fullPath = $uploadDir . '/' . $gallery;

                        if (!move_uploaded_file($tmpName, $fullPath)) {
                            echo "Failed to move uploaded file: " . $originalName;
                            continue;
                        }

                        $imageService = \Config\Services::image();
                        if (!$imageService->withFile($fullPath)->resize(300, 200, true)->save($thumbDir . '/' . $gallery)) {
                            echo "Thumbnail creation failed for: " . $gallery . "<br>";
                            echo $imageService->getError();
                            continue;
                        }

                        $more_img = [
                            'more_image_room_id' => $id,
                            'more_image_name'    => $gallery
                        ];

                        $this->common_model->InsertData('saiyoojyam_more_image', $more_img);
                    }
                }
            }

            /**/

             $flashdata = array(
                'type' => 'success',
                'msg' => 'Data Updated Successfully',
            );
    
            $this->session->setFlashdata('alert',$flashdata);

            return redirect()->to(site_url('Admin/Rooms/EditWeb/'.$id));
            

        }


        return view('admin/edit_web_room',$data);
    }


    public function Deletemore($id){

        $cond		=	array('more_image_id' => $id);
        $unlink_img = 	$this->common_model->SingleRow('saiyoojyam_more_image',$cond);
        $roomId=$unlink_img->more_image_room_id;
        @unlink(ROOTPATH.'public/uploads/rooms/'.$unlink_img->product_image);
        @unlink(ROOTPATH.'public/uploads/rooms/thumbs/'.$unlink_img->product_image);
        $this->common_model->DeleteData('saiyoojyam_more_image',$cond);
        return redirect()->to(base_url().'admin/Rooms/EditWeb/'.$roomId);

    }

    /**
     * Download Sample Excel Template for Rooms Import
     */
    public function DownloadSample()
    {
        $db = \Config\Database::connect();
        $buildings = $db->table('saiyoojyam_building')->orderBy('building_name', 'ASC')->get()->getResult();
        $roomTypes = $db->table('saiyoojyam_room_type')->orderBy('room_type_name', 'ASC')->get()->getResult();

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        // Sheet 1: Rooms Import Template
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rooms Import Template');

        $headers = [
            'A1' => 'Building Name *',
            'B1' => 'Room Type Name *',
            'C1' => 'Room Name *',
        ];

        foreach ($headers as $cell => $text) {
            $sheet->setCellValue($cell, $text);
            $sheet->getStyle($cell)->getFont()->setBold(true);
            $sheet->getStyle($cell)->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFF1F5F9');
        }

        // Add prefilled sample rows using actual database buildings and room types
        $rowIndex = 2;
        $sampleCount = 0;
        foreach ($buildings as $b) {
            $bTypes = array_filter($roomTypes, function ($rt) use ($b) {
                return (int)$rt->room_type_building_id === (int)$b->building_id;
            });

            foreach ($bTypes as $rt) {
                $sampleRoomName = 'Sample-Room-' . ($sampleCount + 101);
                $sheet->setCellValue('A' . $rowIndex, $b->building_name);
                $sheet->setCellValue('B' . $rowIndex, $rt->room_type_name);
                $sheet->setCellValueExplicit('C' . $rowIndex, $sampleRoomName, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $rowIndex++;
                $sampleCount++;
                if ($sampleCount >= 4) break 2;
            }
        }

        if ($sampleCount === 0) {
            $sheet->setCellValue('A2', 'Main Building');
            $sheet->setCellValue('B2', '3 Share');
            $sheet->setCellValueExplicit('C2', '101', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }

        foreach (range('A', 'C') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Sheet 2: Reference Guide - Available Buildings & Room Types
        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('Reference Guide');
        $refHeaders = [
            'A1' => 'Building Name',
            'B1' => 'Available Room Type',
            'C1' => 'Capacity',
            'D1' => 'Building ID',
            'E1' => 'Room Type ID',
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
            $bTypes = array_filter($roomTypes, function ($rt) use ($b) {
                return (int)$rt->room_type_building_id === (int)$b->building_id;
            });

            if (empty($bTypes)) {
                $refSheet->setCellValue('A' . $refRow, $b->building_name);
                $refSheet->setCellValue('B' . $refRow, '(No room types created)');
                $refSheet->setCellValue('C' . $refRow, '-');
                $refSheet->setCellValue('D' . $refRow, $b->building_id);
                $refSheet->setCellValue('E' . $refRow, '-');
                $refRow++;
            } else {
                foreach ($bTypes as $rt) {
                    $refSheet->setCellValue('A' . $refRow, $b->building_name);
                    $refSheet->setCellValue('B' . $refRow, $rt->room_type_name);
                    $refSheet->setCellValue('C' . $refRow, $rt->room_type_capacity);
                    $refSheet->setCellValue('D' . $refRow, $b->building_id);
                    $refSheet->setCellValue('E' . $refRow, $rt->room_type_id);
                    $refRow++;
                }
            }
        }

        foreach (range('A', 'E') as $col) {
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
            ['Building Name', 'Required', 'Building name (or ID). If a building name does not exist yet, it will be created automatically.'],
            ['Room Type Name', 'Required', 'Room Type for that building (or ID). If it does not exist yet for that building, it will be created automatically.'],
            ['Room Name', 'Required', 'Unique room name (e.g., 101, 1A-ANX). Duplicate room names in the file or already in the database are skipped automatically.'],
            ['Capacity', 'Optional', 'Numeric bed capacity used when auto-creating a new Room Type (if omitted, inferred from Room Type name or defaults to 1).'],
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

        $fileName = 'Rooms_Import_Template_' . date('Ymd_His') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit();
    }

    /**
     * Import Rooms from Excel / CSV file (skipping duplicate/repeated data)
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

        $tempPath = $file->getTempName();
        $sheetGroups = [];

        $readSheetLimited = static function (\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet): array {
            $highestRow = $sheet->getHighestDataRow();
            $highestColumn = $sheet->getHighestDataColumn();
            $highestColumnIndex = min(50, \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestColumn));

            $rows = [];
            for ($row = 1; $row <= $highestRow; $row++) {
                $rowData = [];
                for ($col = 1; $col <= $highestColumnIndex; $col++) {
                    $rowData[] = $sheet->getCell([$col, $row])->getValue();
                }
                $rows[] = $rowData;
            }
            return $rows;
        };

        try {
            if ($ext === 'csv') {
                $csvRows = [];
                $handle = fopen($tempPath, 'r');
                if ($handle !== false) {
                    $bom = fread($handle, 3);
                    if ($bom !== "\xEF\xBB\xBF") {
                        rewind($handle);
                    }
                    while (($data = fgetcsv($handle, 1000, ',')) !== false) {
                        $csvRows[] = $data;
                    }
                    fclose($handle);
                }
                if (!empty($csvRows)) {
                    $sheetGroups[] = ['title' => 'CSV', 'rows' => $csvRows];
                }
            } else {
                $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($tempPath);
                $reader->setReadDataOnly(true);
                $spreadsheet = $reader->load($tempPath);

                foreach ($spreadsheet->getAllSheets() as $candidateSheet) {
                    $title = trim($candidateSheet->getTitle());
                    $titleLower = strtolower($title);
                    if (str_contains($titleLower, 'reference') || str_contains($titleLower, 'instruction')) {
                        continue;
                    }
                    $rows = $readSheetLimited($candidateSheet);
                    if (empty($rows)) continue;

                    // Skip resident-only sheets if workbook also contains dedicated room sheets
                    $firstHeaderText = strtolower(implode(' ', array_map(static fn($v) => trim((string)$v), $rows[0] ?? [])));
                    $looksLikeInmateSheet = str_contains($firstHeaderText, 'phone') || str_contains($firstHeaderText, 'whatsapp') || str_contains($firstHeaderText, 'email') || str_contains($firstHeaderText, 'guardian');
                    if ($spreadsheet->getSheetCount() > 1 && $looksLikeInmateSheet) {
                        continue;
                    }
                    $sheetGroups[] = ['title' => $title, 'rows' => $rows];
                }

                if (empty($sheetGroups)) {
                    $activeSheet = $spreadsheet->getActiveSheet();
                    $sheetGroups[] = ['title' => $activeSheet->getTitle(), 'rows' => $readSheetLimited($activeSheet)];
                }
            }
        } catch (\Throwable $e) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'Error reading file: ' . $e->getMessage()
            ]);
        }

        $rawRows = [];
        if (count($sheetGroups) === 1) {
            $rawRows = $sheetGroups[0]['rows'];
        } elseif (count($sheetGroups) > 1) {
            // Merge rows from multiple room sheets (skipping duplicate header rows on subsequent sheets)
            foreach ($sheetGroups as $gIdx => $group) {
                $gRows = $group['rows'];
                if ($gIdx > 0 && !empty($gRows)) {
                    $firstLine = strtolower(implode(' ', array_map(static fn($v) => trim((string)$v), $gRows[0])));
                    if (str_contains($firstLine, 'building') || str_contains($firstLine, 'room')) {
                        array_shift($gRows);
                    }
                }
                foreach ($gRows as $gr) {
                    $rawRows[] = $gr;
                }
            }
        }

        if (empty($rawRows)) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'The uploaded spreadsheet contains no data rows.'
            ]);
        }

        $db = \Config\Database::connect();
        $buildings = $db->table('saiyoojyam_building')->get()->getResult();
        $roomTypes = $db->table('saiyoojyam_room_type')->get()->getResult();
        $existingRooms = $db->table('saiyoojyam_rooms')
            ->select('rooms_id, rooms_building, rooms_type, rooms_name')
            ->get()
            ->getResult();

        $normalize = static function ($value): string {
            return strtolower(preg_replace('/\s+/', ' ', trim((string)$value)));
        };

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

        $roomTypeMapById = [];
        $roomTypeMapByBuildingAndName = [];
        foreach ($roomTypes as $rt) {
            $roomTypeMapById[(int)$rt->room_type_id] = $rt;
            $compositeKey = (int)$rt->room_type_building_id . '_' . $normalize($rt->room_type_name);
            $roomTypeMapByBuildingAndName[$compositeKey] = $rt;
        }

        // Preload existing room names from DB for duplicate prevention
        $existingRoomNames = [];
        foreach ($existingRooms as $er) {
            $normName = $normalize($er->rooms_name);
            if ($normName !== '') {
                $existingRoomNames[$normName] = $er;
            }
        }

        // Header detection (default: 0=Building, 1=Room Type, 2=Room Name, optional Capacity)
        $headerRow = array_shift($rawRows);
        $colBuilding = 0;
        $colRoomType = 1;
        $colRoomName = 2;
        $colCapacity = null;

        $hasDetectedHeader = false;
        foreach ($headerRow as $cIdx => $cVal) {
            $colName = $normalize($cVal);
            if ($colName === '') continue;

            if (str_contains($colName, 'building') || str_contains($colName, 'property') || str_contains($colName, 'hostel')) {
                $colBuilding = $cIdx;
                $hasDetectedHeader = true;
            } elseif (str_contains($colName, 'type') || str_contains($colName, 'sharing')) {
                $colRoomType = $cIdx;
                $hasDetectedHeader = true;
            } elseif (str_contains($colName, 'capacity') || str_contains($colName, 'beds') || str_contains($colName, 'bed')) {
                $colCapacity = $cIdx;
                $hasDetectedHeader = true;
            } elseif (str_contains($colName, 'room') || str_contains($colName, 'name')) {
                $colRoomName = $cIdx;
                $hasDetectedHeader = true;
            }
        }

        $rowNum = 1;
        if (!$hasDetectedHeader) {
            $firstColVal = trim((string)($headerRow[$colBuilding] ?? ''));
            $firstMatchesBuilding = ($firstColVal !== '' && (
                (is_numeric($firstColVal) && isset($buildingMap[(int)$firstColVal])) ||
                isset($buildingMap[$normalize($firstColVal)])
            ));
            if ($firstMatchesBuilding) {
                array_unshift($rawRows, $headerRow);
                $rowNum = 0;
            }
        }

        if (empty($rawRows)) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'The uploaded spreadsheet contains no data rows.'
            ]);
        }

        $seenFileRoomNames     = [];
        $importedCount         = 0;
        $skippedCount          = 0;
        $createdBuildingsCount = 0;
        $createdRoomTypesCount = 0;
        $logs                  = [];
        $now                   = date('Y-m-d H:i:s');
        $today                 = date('Y-m-d');

        $inferCapacity = static function (string $rtName, string $rawCap): int {
            if ($rawCap !== '' && is_numeric($rawCap) && (int)$rawCap > 0) {
                return (int)$rawCap;
            }
            if (preg_match('/\b(\d+)\s*share/i', $rtName, $m) || preg_match('/^(\d+)\b/', $rtName, $m)) {
                return max(1, (int)$m[1]);
            }
            if (stripos($rtName, 'single') !== false) return 1;
            if (stripos($rtName, 'double') !== false || stripos($rtName, 'twin') !== false) return 2;
            if (stripos($rtName, 'triple') !== false) return 3;
            return 1;
        };

        foreach ($rawRows as $row) {
            $rowNum++;

            $nonEmpty = array_filter($row, function ($v) {
                return trim((string)$v) !== '';
            });
            if (empty($nonEmpty)) continue;

            $rawBuilding = preg_replace('/\s+/', ' ', trim((string)($row[$colBuilding] ?? '')));
            $rawRoomType = preg_replace('/\s+/', ' ', trim((string)($row[$colRoomType] ?? '')));
            $rawRoomName = preg_replace('/\s+/', ' ', trim((string)($row[$colRoomName] ?? '')));
            $rawCapacity = ($colCapacity !== null && isset($row[$colCapacity])) ? trim((string)$row[$colCapacity]) : '';

            // 1. Validate required fields
            if ($rawBuilding === '' || $rawRoomType === '' || $rawRoomName === '') {
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Missing required field(s) (Building: '{$rawBuilding}', Room Type: '{$rawRoomType}', Room Name: '{$rawRoomName}')."
                ];
                continue;
            }

            // 2. Duplicate check within uploaded spreadsheet & against database
            $normRoomName = $normalize($rawRoomName);

            if (isset($seenFileRoomNames[$normRoomName])) {
                $prevRow = $seenFileRoomNames[$normRoomName];
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Duplicate in spreadsheet skipped ('{$rawRoomName}'). Room name was already entered in row {$prevRow}."
                ];
                continue;
            }

            if (isset($existingRoomNames[$normRoomName])) {
                $conflict = $existingRoomNames[$normRoomName];
                $conflictBName = $buildingNameById[(int)$conflict->rooms_building] ?? 'Unknown Building';
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Duplicate room skipped ('{$rawRoomName}'). Already exists in database ({$conflictBName})."
                ];
                continue;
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
                        'message' => "Row $rowNum: Building ID '{$rawBuilding}' does not exist for room '{$rawRoomName}'."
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
                            'message' => "Row $rowNum: Failed to create Building '{$rawBuilding}': " . $bEx->getMessage()
                        ];
                        continue;
                    }

                    if ($newBuildingId && is_numeric($newBuildingId)) {
                        $matchedBuilding = (object)[
                            'building_id'   => (int)$newBuildingId,
                            'building_name' => $rawBuilding,
                            'building_slug' => $bSlug,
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
                            'message' => "Row $rowNum: Could not create Building '{$rawBuilding}' for room '{$rawRoomName}'."
                        ];
                        continue;
                    }
                }
            }

            $bId = (int)$matchedBuilding->building_id;

            // 4. Resolve Room Type for this Building (or insert if it does not exist)
            $matchedRoomType = null;
            $roomTypeCreatedNow = false;
            if (is_numeric($rawRoomType)) {
                if (isset($roomTypeMapById[(int)$rawRoomType]) && (int)$roomTypeMapById[(int)$rawRoomType]->room_type_building_id === $bId) {
                    $matchedRoomType = $roomTypeMapById[(int)$rawRoomType];
                } else {
                    $skippedCount++;
                    $logs[] = [
                        'row'     => $rowNum,
                        'status'  => 'skipped',
                        'message' => "Row $rowNum: Room Type ID '{$rawRoomType}' not found in Building '{$matchedBuilding->building_name}' for room '{$rawRoomName}'."
                    ];
                    continue;
                }
            } else {
                $cleanRt = $normalize($rawRoomType);
                $rtKey = $bId . '_' . $cleanRt;
                if (isset($roomTypeMapByBuildingAndName[$rtKey])) {
                    $matchedRoomType = $roomTypeMapByBuildingAndName[$rtKey];
                } else {
                    $rtCap = $inferCapacity($rawRoomType, $rawCapacity);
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
                            'message' => "Row $rowNum: Failed to create Room Type '{$rawRoomType}' in Building '{$matchedBuilding->building_name}': " . $rtEx->getMessage()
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
                        $roomTypes[] = $matchedRoomType;
                        $createdRoomTypesCount++;
                        $roomTypeCreatedNow = true;
                    } else {
                        $skippedCount++;
                        $logs[] = [
                            'row'     => $rowNum,
                            'status'  => 'skipped',
                            'message' => "Row $rowNum: Could not create Room Type '{$rawRoomType}' in Building '{$matchedBuilding->building_name}'."
                        ];
                        continue;
                    }
                }
            }

            $rtId = (int)$matchedRoomType->room_type_id;
            $capacity = !empty($matchedRoomType->room_type_capacity) ? max(1, (int)$matchedRoomType->room_type_capacity) : 1;
            $slug = $this->common_model->CreateSlug($rawRoomName, 'rooms_slug', 'saiyoojyam_rooms');

            $insertData = [
                'rooms_building'         => $bId,
                'rooms_type'             => $rtId,
                'rooms_name'             => $rawRoomName,
                'rooms_capacity'         => $capacity,
                'rooms_ac_type'          => '',
                'rooms_description'      => '',
                'rooms_features'         => '',
                'rooms_image'            => '',
                'rooms_slug'             => $slug,
                'rooms_meta_title'       => '',
                'rooms_meta_description' => '',
                'rooms_meta_keyword'     => '',
                'rooms_status'           => 'available',
                'rooms_created_at'       => $now,
                'rooms_updated_at'       => $now,
            ];

            try {
                $newId = $this->common_model->InsertData('saiyoojyam_rooms', $insertData);
            } catch (\Throwable $dbEx) {
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Database error while saving room '{$rawRoomName}': " . $dbEx->getMessage()
                ];
                continue;
            }

            if ($newId && is_numeric($newId)) {
                $seenFileRoomNames[$normRoomName] = $rowNum;
                $existingRoomNames[$normRoomName] = (object)[
                    'rooms_id'       => (int)$newId,
                    'rooms_building' => $bId,
                    'rooms_type'     => $rtId,
                    'rooms_name'     => $rawRoomName,
                ];

                $autoNotes = [];
                if ($buildingCreatedNow) $autoNotes[] = 'New Building created';
                if ($roomTypeCreatedNow) $autoNotes[] = 'New Room Type created';
                $autoSuffix = !empty($autoNotes) ? ' [' . implode(', ', $autoNotes) . ']' : '';

                $importedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'success',
                    'message' => "Row $rowNum: Room '{$rawRoomName}' imported successfully ({$matchedBuilding->building_name} - {$matchedRoomType->room_type_name}, Capacity: {$capacity}).{$autoSuffix}"
                ];
            } else {
                $skippedCount++;
                $logs[] = [
                    'row'     => $rowNum,
                    'status'  => 'skipped',
                    'message' => "Row $rowNum: Could not save room '{$rawRoomName}'."
                ];
            }
        }

        $overallStatus = ($importedCount > 0);
        $extraParts = [];
        if ($createdBuildingsCount > 0) $extraParts[] = "{$createdBuildingsCount} building(s) created";
        if ($createdRoomTypesCount > 0) $extraParts[] = "{$createdRoomTypesCount} room type(s) created";
        $extraText = !empty($extraParts) ? ' (' . implode(', ', $extraParts) . ')' : '';
        $message = "Import finished: {$importedCount} room(s) imported, {$skippedCount} row(s) skipped{$extraText}.";

        return $this->response->setJSON([
            'status'                  => $overallStatus,
            'message'                 => $message,
            'imported_count'          => $importedCount,
            'skipped_count'           => $skippedCount,
            'created_buildings_count' => $createdBuildingsCount,
            'created_room_types_count'=> $createdRoomTypesCount,
            'total_rows'              => count($rawRows),
            'logs'                    => $logs
        ]);
    }

}
