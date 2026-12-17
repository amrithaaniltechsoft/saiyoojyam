<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;

class RoomTypes extends BaseController
{
    public function index(){

        $building = $this->request->getGet('building') ?? '';
        $room_type = $this->request->getGet('room_type') ?? '';

        $db = \Config\Database::connect();
        $builder = $db->table('saiyoojyam_room_type');

        if (!empty($building)) {
            $builder->where('room_type_building_id', $building);
        }

        if (!empty($room_type)) {
            $builder->where('room_type_id', $room_type);
        }

        $builder->orderBy('room_type_id', 'DESC');
        $data['pagedata'] = $builder->get()->getResult();

        $data['buildings'] = $this->common_model->FetchAllOrder('saiyoojyam_building', 'building_name', 'ASC');

        if (!empty($building)) {
            $data['rooms_types'] = $this->common_model->FetchWhereOrderby('saiyoojyam_room_type', array('room_type_building_id' => $building), 'room_type_name', 'ASC');
        } else {
            $data['rooms_types'] = $this->common_model->FetchAllOrder('saiyoojyam_room_type', 'room_type_name', 'ASC');
        }

        $data['selected_building']  = $building;
        $data['selected_room_type'] = $room_type;

        return view('admin/view_room_type', $data);
    }


   

    public function Add(){

        $data['building'] = $this->common_model->FetchAllOrder('saiyoojyam_building','building_id','DESC');

        if ($this->request->getMethod() === 'POST') {

            $insert_data = $this->request->getPost();

            $insert_data['room_type_name'] = preg_replace('/\s+/', ' ', trim($insert_data['room_type_name']));
            $insert_data['room_type_capacity'] = !empty($insert_data['room_type_capacity']) ? max(1, (int)$insert_data['room_type_capacity']) : 1;

            $existing = $this->common_model->SingleRowTrimmedWhere('saiyoojyam_room_type','room_type_name',$insert_data['room_type_name'],array('room_type_building_id' => $insert_data['room_type_building_id']));

            if(!empty($existing)){

                $response['status'] = "false";

                $response['msg'] = "Room type already exists";

                echo json_encode($response);
                return;

            }

            $insert_data['room_type_slug'] = $this->common_model->CreateSlug($insert_data['room_type_name'],'room_type_name','saiyoojyam_room_type');
            
            $insert_data['room_type_created_at'] = date('Y-m-d'); 

            $id = $this->common_model->InsertData('saiyoojyam_room_type',$insert_data);

            $response['status'] = "true";

            $response['msg'] = "Data Added Successfully";

            echo json_encode($response);
            return;

        }

        return view('admin/add_room_type',$data);


    }

    public function Edit($id){

        $db = \Config\Database::connect();

        $data['building'] = $this->common_model->FetchAllOrder('saiyoojyam_building','building_id','DESC');

        $data['room_type'] = $this->common_model->SingleRow('saiyoojyam_room_type',array('room_type_id' => $id)); 
        
        // Find existing rooms of this room type and check their active occupancy
        $roomsOfType = [];
        $maxOccupied = 0;
        $occupiedRoomDetails = [];
        if ($db->tableExists('saiyoojyam_rooms')) {
            $roomsOfType = $db->table('saiyoojyam_rooms')
                ->where('rooms_type', (int)$id)
                ->get()->getResult();

            foreach ($roomsOfType as $rm) {
                $occCount = $db->table('saiyoojyam_inmates')
                    ->where('inmates_rooms', (int)$rm->rooms_id)
                    ->whereNotIn('inmates_status', ['checked_out', 'checkout', 'rejected', 'cancelled', 'inactive'])
                    ->countAllResults();

                if ($occCount > 0) {
                    $occupiedRoomDetails[] = [
                        'room_id'   => $rm->rooms_id,
                        'room_name' => $rm->rooms_name,
                        'occupied'  => $occCount,
                    ];
                }
                if ($occCount > $maxOccupied) {
                    $maxOccupied = $occCount;
                }
            }
        }

        $data['min_allowed_capacity'] = max(1, $maxOccupied);
        $data['occupied_rooms_info'] = $occupiedRoomDetails;

        if ($this->request->getMethod() === 'POST') {

            $update_data = $this->request->getPost();
            $newCapacity = !empty($update_data['room_type_capacity']) ? (int)$update_data['room_type_capacity'] : 1;

            if ($newCapacity < 1) {
                $flashdata = array(
                    'type' => 'error',
                    'msg'  => 'Capacity must be at least 1.',
                );
                $this->session->setFlashdata('alert', $flashdata);
                return redirect()->to(site_url('Admin/RoomTypes/Edit/' . $id));
            }

            // CRITICAL VALIDATION: Cannot reduce capacity below the active occupancy of any room of this type!
            if ($newCapacity < $maxOccupied) {
                $conflictingRooms = [];
                foreach ($occupiedRoomDetails as $ord) {
                    if ($ord['occupied'] > $newCapacity) {
                        $conflictingRooms[] = "Room '" . $ord['room_name'] . "' (" . $ord['occupied'] . " active inmates)";
                    }
                }
                $conflictList = implode(', ', $conflictingRooms);

                $flashdata = array(
                    'type' => 'error',
                    'msg'  => "Cannot reduce capacity to {$newCapacity}. The following room(s) have more active inmates than {$newCapacity}: {$conflictList}. Please reallocate or check out inmates before reducing capacity.",
                );
                $this->session->setFlashdata('alert', $flashdata);
                return redirect()->to(site_url('Admin/RoomTypes/Edit/' . $id));
            }

            $update_data['room_type_updated_at'] = date('Y-m-d'); 

            if($data['room_type']->room_type_slug==$this->request->getPost('room_type_name'))
            {
                $slug = $data['room_type']->room_type_slug;
            }
            else
            {
                $slug = $this->common_model->CreateSlug($update_data['room_type_name'],'room_type_name','saiyoojyam_room_type');
            }

            $update_data['room_type_slug'] = $slug;
            $update_data['room_type_capacity'] = $newCapacity;

            $this->common_model->EditData($update_data,array('room_type_id' => $id),'saiyoojyam_room_type');

            // Keep rooms_capacity for existing rooms of this room type synchronized
            $this->common_model->EditData(['rooms_capacity' => (int)$newCapacity], array('rooms_type' => $id), 'saiyoojyam_rooms');

            $flashdata = array(
                'type' => 'success',
                'msg'  => 'Data Updated Successfully',
            );
    
            $this->session->setFlashdata('alert',$flashdata);

            return redirect()->to(site_url('Admin/RoomTypes/Edit/'.$id));

        }


        return view('admin/edit_room_type',$data);
    }


    public function Delete($id){

        $room_type = $this->common_model->SingleRow('saiyoojyam_rooms',array('rooms_type' => $id)); 


        if(empty($room_type)){

            $this->common_model->DeleteData('saiyoojyam_room_type',array('room_type_id' => $id));

            $flashdata = array(
                'type' => 'success',
                'msg' => 'Date Deleted Successfully',
            );

            $this->session->setFlashdata('alert',$flashdata);
  

        }
        else{

             $flashdata = array(
                'type' => 'error',
                'msg' => 'Cannot delete: Date is currently in use',
            );

            $this->session->setFlashdata('alert',$flashdata);
        }

        return redirect()->to(site_url().'Admin/RoomTypes');
    }

    /**
     * Download a multi-sheet Excel template for importing Room Types.
     */
    public function DownloadSample()
    {
        if (ob_get_level()) {
            ob_end_clean();
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

        // Sheet 1: Room Types Import Template
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Room Types Import Template');

        $headers = [
            'A1' => 'Building Name *',
            'B1' => 'Room Type Name *',
            'C1' => 'Capacity',
        ];

        foreach ($headers as $cell => $text) {
            $sheet->setCellValue($cell, $text);
        }

        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '696CFF'],
            ],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
            ],
        ];
        $sheet->getStyle('A1:C1')->applyFromArray($headerStyle);
        $sheet->getRowDimension(1)->setRowHeight(26);

        $buildings = $this->common_model->FetchAllOrder('saiyoojyam_building', 'building_name', 'ASC');
        $firstBuilding = !empty($buildings) ? $buildings[0]->building_name : 'Saiyoojyam Main';
        $secondBuilding = count($buildings) > 1 ? $buildings[1]->building_name : $firstBuilding;

        $sampleRows = [
            [$firstBuilding, 'Single Room', 1],
            [$firstBuilding, '2 Share Room', 2],
            [$secondBuilding, '3 Share Room', 3],
        ];

        $rowNum = 2;
        foreach ($sampleRows as $sample) {
            $sheet->setCellValue('A' . $rowNum, $sample[0]);
            $sheet->setCellValue('B' . $rowNum, $sample[1]);
            $sheet->setCellValue('C' . $rowNum, $sample[2]);
            $rowNum++;
        }

        foreach (['A', 'B', 'C'] as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Sheet 2: Reference Guide (Existing Buildings & Room Types)
        $refSheet = $spreadsheet->createSheet();
        $refSheet->setTitle('Reference Guide');
        $refSheet->setCellValue('A1', 'Existing Buildings (Use Name or ID)');
        $refSheet->setCellValue('B1', 'Building ID');
        $refSheet->setCellValue('D1', 'Existing Room Types');
        $refSheet->setCellValue('E1', 'Building');
        $refSheet->setCellValue('F1', 'Capacity');
        $refSheet->getStyle('A1:B1')->applyFromArray($headerStyle);
        $refSheet->getStyle('D1:F1')->applyFromArray($headerStyle);

        $buildingMap = [];
        $bRow = 2;
        if (!empty($buildings)) {
            foreach ($buildings as $b) {
                $buildingMap[(int) $b->building_id] = $b->building_name;
                $refSheet->setCellValue('A' . $bRow, $b->building_name);
                $refSheet->setCellValue('B' . $bRow, (int) $b->building_id);
                $bRow++;
            }
        }

        $roomTypes = $this->common_model->FetchAllOrder('saiyoojyam_room_type', 'room_type_name', 'ASC');
        $rtRow = 2;
        if (!empty($roomTypes)) {
            foreach ($roomTypes as $rt) {
                $refSheet->setCellValue('D' . $rtRow, $rt->room_type_name);
                $refSheet->setCellValue('E' . $rtRow, $buildingMap[(int) $rt->room_type_building_id] ?? '');
                $refSheet->setCellValue('F' . $rtRow, (int) $rt->room_type_capacity);
                $rtRow++;
            }
        }

        foreach (['A', 'B', 'D', 'E', 'F'] as $col) {
            $refSheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Sheet 3: Import Instructions
        $instSheet = $spreadsheet->createSheet();
        $instSheet->setTitle('Import Instructions');
        $instSheet->setCellValue('A1', 'Column');
        $instSheet->setCellValue('B1', 'Requirement');
        $instSheet->setCellValue('C1', 'Notes');
        $instSheet->getStyle('A1:C1')->applyFromArray($headerStyle);

        $instructions = [
            ['Building Name *', 'Required', 'Exact Building Name (or Building ID) from Reference Guide. Unknown building names are created automatically.'],
            ['Room Type Name *', 'Required', 'Name of the room type (e.g. Single Room, 2 Share Room, 4 Share AC). Duplicates per building are skipped.'],
            ['Capacity', 'Optional (numeric)', 'Number of beds/persons (e.g. 1, 2, 3). If omitted or invalid, capacity is inferred from Room Type Name (defaults to 1).'],
        ];
        $iRow = 2;
        foreach ($instructions as $inst) {
            $instSheet->setCellValue('A' . $iRow, $inst[0]);
            $instSheet->setCellValue('B' . $iRow, $inst[1]);
            $instSheet->setCellValue('C' . $iRow, $inst[2]);
            $iRow++;
        }
        foreach (['A', 'B', 'C'] as $col) {
            $instSheet->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'room_types_import_sample_' . date('Ymd') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    /**
     * Import Room Types from uploaded Excel (.xlsx/.xls) or CSV file.
     */
    public function Import()
    {
        if (!$this->request->is('post') && empty($_FILES['excel_file'])) {
            return $this->response->setJSON([
                'status' => 'error',
                'message' => 'Invalid request method.',
            ]);
        }

        $file = $this->request->getFile('excel_file');
        if (!$file || !$file->isValid()) {
            $err = $file ? $file->getErrorString() : 'No file uploaded.';
            return $this->response->setJSON([
                'status' => 'error',
                'message' => 'File upload failed: ' . $err,
            ]);
        }

        $ext = strtolower($file->getClientExtension());
        if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            return $this->response->setJSON([
                'status' => 'error',
                'message' => 'Invalid file format. Please upload an .xlsx, .xls, or .csv file.',
            ]);
        }

        $tempPath = $file->getTempName();
        $cleanCsvPath = null;

        try {
            if ($ext === 'csv') {
                $rawContent = file_get_contents($tempPath);
                if (substr($rawContent, 0, 3) === "\xEF\xBB\xBF") {
                    $rawContent = substr($rawContent, 3);
                }
                $cleanCsvPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('rt_csv_', true) . '.csv';
                file_put_contents($cleanCsvPath, $rawContent);
                $reader = new \PhpOffice\PhpSpreadsheet\Reader\Csv();
                $spreadsheet = $reader->load($cleanCsvPath);
            } else {
                $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($tempPath);
                $reader->setReadDataOnly(true);
                $spreadsheet = $reader->load($tempPath);
            }
        } catch (\Throwable $e) {
            if ($cleanCsvPath && file_exists($cleanCsvPath)) {
                @unlink($cleanCsvPath);
            }
            return $this->response->setJSON([
                'status' => 'error',
                'message' => 'Failed to read spreadsheet: ' . $e->getMessage(),
            ]);
        }

        if ($cleanCsvPath && file_exists($cleanCsvPath)) {
            @unlink($cleanCsvPath);
        }

        // Preload buildings by ID, normalized name, and slug
        $allBuildings = $this->common_model->FetchAllOrder('saiyoojyam_building', 'building_id', 'ASC');
        $buildingsById = [];
        $buildingsByName = [];
        $buildingsBySlug = [];
        foreach ($allBuildings as $b) {
            $bId = (int) $b->building_id;
            $normName = strtolower(preg_replace('/\s+/', ' ', trim((string) $b->building_name)));
            $buildingsById[$bId] = $b;
            $buildingsByName[$normName] = $b;
            if (!empty($b->building_slug)) {
                $buildingsBySlug[strtolower(trim((string) $b->building_slug))] = $b;
            }
        }

        // Preload existing room types per building to guard against duplicates
        $allRoomTypes = $this->common_model->FetchAllOrder('saiyoojyam_room_type', 'room_type_id', 'ASC');
        $existingRoomTypes = [];
        foreach ($allRoomTypes as $rt) {
            $key = ((int) $rt->room_type_building_id) . '_' . strtolower(preg_replace('/\s+/', ' ', trim((string) $rt->room_type_name)));
            $existingRoomTypes[$key] = true;
        }

        $inferCapacity = static function (string $name, $rawCap): int {
            if (is_numeric($rawCap) && (int) $rawCap > 0) {
                return (int) $rawCap;
            }
            $lower = strtolower($name);
            if (preg_match('/\b(\d+)\b/', $lower, $m) && (int) $m[1] > 0) {
                return (int) $m[1];
            }
            if (strpos($lower, 'single') !== false) {
                return 1;
            }
            if (strpos($lower, 'double') !== false || strpos($lower, 'twin') !== false) {
                return 2;
            }
            if (strpos($lower, 'triple') !== false) {
                return 3;
            }
            if (strpos($lower, 'quad') !== false) {
                return 4;
            }
            return 1;
        };

        $readSheetLimited = static function ($sheet): array {
            $highestRow = min((int) $sheet->getHighestDataRow(), 5000);
            $highestColIndex = min(
                \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn()),
                20
            );
            $rows = [];
            for ($r = 1; $r <= $highestRow; $r++) {
                $rowArr = [];
                $hasData = false;
                for ($c = 1; $c <= $highestColIndex; $c++) {
                    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
                    $val = $sheet->getCell($colLetter . $r)->getValue();
                    if ($val instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
                        $val = $val->getPlainText();
                    }
                    $strVal = is_null($val) ? '' : trim((string) $val);
                    if ($strVal !== '') {
                        $hasData = true;
                    }
                    $rowArr[] = $strVal;
                }
                if ($hasData) {
                    $rows[$r] = $rowArr;
                }
            }
            return $rows;
        };

        $importedCount = 0;
        $skippedCount = 0;
        $logs = [];
        $seenInFile = [];
        $processedAnySheet = false;

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $sheetTitle = strtolower(trim($sheet->getTitle()));
            if (strpos($sheetTitle, 'reference') !== false || strpos($sheetTitle, 'instruction') !== false) {
                continue;
            }

            $rows = $readSheetLimited($sheet);
            if (empty($rows)) {
                continue;
            }

            // Detect header row & columns
            $headerRowNum = null;
            $colBuilding = 0;
            $colRoomType = 1;
            $colCapacity = 2;

            foreach ($rows as $rNum => $rowVals) {
                $joined = strtolower(implode(' ', $rowVals));
                if (
                    (strpos($joined, 'building') !== false || strpos($joined, 'hostel') !== false || strpos($joined, 'property') !== false) &&
                    (strpos($joined, 'room type') !== false || strpos($joined, 'type') !== false || strpos($joined, 'sharing') !== false)
                ) {
                    $headerRowNum = $rNum;
                    $colBuilding = null;
                    $colRoomType = null;
                    $colCapacity = null;

                    foreach ($rowVals as $idx => $hText) {
                        $h = strtolower(trim(str_replace('*', '', $hText)));
                        if ($colBuilding === null && (strpos($h, 'building') !== false || strpos($h, 'hostel') !== false || strpos($h, 'property') !== false)) {
                            $colBuilding = $idx;
                        } elseif ($colRoomType === null && (strpos($h, 'room type') !== false || strpos($h, 'type') !== false || strpos($h, 'sharing') !== false)) {
                            $colRoomType = $idx;
                        } elseif ($colCapacity === null && (strpos($h, 'capacity') !== false || strpos($h, 'bed') !== false || strpos($h, 'person') !== false)) {
                            $colCapacity = $idx;
                        }
                    }

                    if ($colBuilding === null) {
                        $colBuilding = 0;
                    }
                    if ($colRoomType === null) {
                        $colRoomType = 1;
                    }
                    if ($colCapacity === null) {
                        $colCapacity = 2;
                    }
                    break;
                }
            }

            // If no explicit header row found, assume first row is header only if it contains non-data labels
            if ($headerRowNum === null) {
                $firstRowKey = array_key_first($rows);
                $headerRowNum = $firstRowKey;
            }

            $processedAnySheet = true;

            foreach ($rows as $rNum => $rowVals) {
                if ($rNum <= $headerRowNum) {
                    continue;
                }

                $rawBuilding = preg_replace('/\s+/', ' ', trim((string) ($rowVals[$colBuilding] ?? '')));
                $rawRoomType = preg_replace('/\s+/', ' ', trim((string) ($rowVals[$colRoomType] ?? '')));
                $rawCapacity = trim((string) ($rowVals[$colCapacity] ?? ''));

                if ($rawBuilding === '' && $rawRoomType === '') {
                    continue;
                }

                if ($rawBuilding === '') {
                    $skippedCount++;
                    $logs[] = ['row' => $rNum, 'status' => 'error', 'message' => 'Missing Building Name.'];
                    continue;
                }

                if ($rawRoomType === '') {
                    $skippedCount++;
                    $logs[] = ['row' => $rNum, 'status' => 'error', 'message' => 'Missing Room Type Name.'];
                    continue;
                }

                // Resolve building (by ID, exact normalized name, or slug; auto-create unknown non-numeric building names)
                $buildingObj = null;
                $normBuilding = strtolower($rawBuilding);
                if (ctype_digit($rawBuilding)) {
                    $buildingObj = $buildingsById[(int) $rawBuilding] ?? null;
                    if (!$buildingObj) {
                        $skippedCount++;
                        $logs[] = ['row' => $rNum, 'status' => 'error', 'message' => "Building ID '{$rawBuilding}' not found."];
                        continue;
                    }
                } else {
                    $buildingObj = $buildingsByName[$normBuilding] ?? ($buildingsBySlug[$normBuilding] ?? null);
                    if (!$buildingObj) {
                        $newBuildingData = [
                            'building_name' => $rawBuilding,
                            'building_slug' => $this->common_model->CreateSlug($rawBuilding, 'building_name', 'saiyoojyam_building'),
                            'building_admission_fees' => '0.00',
                            'building_caution_deposit' => '0.00',
                            'building_created_at' => date('Y-m-d H:i:s'),
                            'building_updated_at' => date('Y-m-d H:i:s'),
                        ];
                        $newBId = $this->common_model->InsertData('saiyoojyam_building', $newBuildingData);
                        if (!$newBId) {
                            $skippedCount++;
                            $logs[] = ['row' => $rNum, 'status' => 'error', 'message' => "Failed to create building '{$rawBuilding}'."];
                            continue;
                        }
                        $buildingObj = (object) array_merge($newBuildingData, ['building_id' => $newBId]);
                        $buildingsById[(int) $newBId] = $buildingObj;
                        $buildingsByName[$normBuilding] = $buildingObj;
                        $buildingsBySlug[strtolower($newBuildingData['building_slug'])] = $buildingObj;
                    }
                }

                $buildingId = (int) $buildingObj->building_id;
                $buildingDisplay = $buildingObj->building_name;
                $dupKey = $buildingId . '_' . strtolower($rawRoomType);

                if (isset($seenInFile[$dupKey])) {
                    $skippedCount++;
                    $logs[] = ['row' => $rNum, 'status' => 'skipped', 'message' => "Duplicate in file: '{$rawRoomType}' already listed for '{$buildingDisplay}'."];
                    continue;
                }

                if (isset($existingRoomTypes[$dupKey])) {
                    $skippedCount++;
                    $logs[] = ['row' => $rNum, 'status' => 'skipped', 'message' => "Already exists: '{$rawRoomType}' in '{$buildingDisplay}'."];
                    continue;
                }

                $capacity = $inferCapacity($rawRoomType, $rawCapacity);

                $insertData = [
                    'room_type_building_id' => $buildingId,
                    'room_type_name' => $rawRoomType,
                    'room_type_capacity' => $capacity,
                    'room_type_slug' => $this->common_model->CreateSlug($rawRoomType, 'room_type_name', 'saiyoojyam_room_type'),
                    'room_type_created_at' => date('Y-m-d H:i:s'),
                ];

                $insertedId = $this->common_model->InsertData('saiyoojyam_room_type', $insertData);
                if ($insertedId) {
                    $importedCount++;
                    $seenInFile[$dupKey] = true;
                    $existingRoomTypes[$dupKey] = true;
                    $logs[] = ['row' => $rNum, 'status' => 'success', 'message' => "Imported '{$rawRoomType}' (Capacity: {$capacity}) for '{$buildingDisplay}'."];
                } else {
                    $skippedCount++;
                    $logs[] = ['row' => $rNum, 'status' => 'error', 'message' => "Database insert failed for '{$rawRoomType}'."];
                }
            }
        }

        if (!$processedAnySheet) {
            return $this->response->setJSON([
                'status' => 'error',
                'message' => 'No valid data sheet found in the uploaded file.',
            ]);
        }

        $overallStatus = $importedCount > 0 ? 'success' : ($skippedCount > 0 ? 'warning' : 'error');
        $summaryMsg = "Import completed: {$importedCount} room type(s) imported, {$skippedCount} row(s) skipped.";

        return $this->response->setJSON([
            'status' => $overallStatus,
            'message' => $summaryMsg,
            'imported_count' => $importedCount,
            'skipped_count' => $skippedCount,
            'logs' => $logs,
        ]);
    }
}
