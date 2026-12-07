<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use Config\Database;

class About extends BaseController
{
    public function index()
    {
        $this->response->setHeader('Access-Control-Allow-Origin', '*');
        $this->response->setHeader('Access-Control-Allow-Methods', 'GET, OPTIONS');
        $this->response->setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization');

        $db = Database::connect();
        if (!$db->tableExists('saiyoojyam_about')) {
            return $this->response->setJSON([
                'status' => true,
                'data'   => null,
            ]);
        }

        $row = $db->table('saiyoojyam_about')->get()->getRow();
        if (empty($row)) {
            return $this->response->setJSON([
                'status' => true,
                'data'   => null,
            ]);
        }

        // Ensure Key Highlights columns exist and have initial defaults if missing
        $fields = $db->getFieldNames('saiyoojyam_about');
        $highlightsAdded = false;
        $hlCols = [
            'highlights_subtitle' => 'VARCHAR(255) NULL',
            'highlights_title'    => 'VARCHAR(255) NULL',
            'highlights_items'    => 'LONGTEXT NULL',
        ];
        foreach ($hlCols as $colName => $colDef) {
            if (!in_array($colName, $fields)) {
                $db->query("ALTER TABLE `saiyoojyam_about` ADD COLUMN `{$colName}` {$colDef};");
                $highlightsAdded = true;
            }
        }
        if ($highlightsAdded || empty($row->highlights_title)) {
            $defaultHighlights = [
                [
                    'label'  => 'Capacity',
                    'value'  => '250 Residents',
                    'detail' => 'Working Women & Students',
                    'icon'   => 'Users',
                ],
                [
                    'label'  => 'Accommodation',
                    'value'  => 'Fully Furnished Rooms',
                    'detail' => 'A/C & Non-A/C Rooms',
                    'icon'   => 'BedDouble',
                ],
                [
                    'label'  => 'Amenities',
                    'value'  => 'Modern Living Essentials',
                    'detail' => "High-Speed Elevator\nImported Furniture\nHigh-Speed Wi-Fi\nHygienic Dining",
                    'icon'   => 'Sparkles',
                ],
            ];
            $idCol = isset($row->about_id) ? 'about_id' : 'id';
            $db->table('saiyoojyam_about')->where($idCol, $row->{$idCol})->update([
                'highlights_subtitle' => 'At a Glance',
                'highlights_title'    => 'Key Highlights & Facilities',
                'highlights_items'    => json_encode($defaultHighlights),
            ]);
            $row = $db->table('saiyoojyam_about')->get()->getRow();
        }

        // Ensure Office Contact & Location columns exist and have initial defaults if missing
        $fields = $db->getFieldNames('saiyoojyam_about');
        $officeAdded = false;
        $officeCols = [
            'office_subtitle' => 'VARCHAR(255) NULL',
            'office_title'    => 'VARCHAR(255) NULL',
            'office_address'  => 'TEXT NULL',
            'office_website'  => 'VARCHAR(255) NULL',
            'office_phone'    => 'VARCHAR(255) NULL',
            'office_email'    => 'VARCHAR(255) NULL',
        ];
        foreach ($officeCols as $colName => $colDef) {
            if (!in_array($colName, $fields)) {
                $db->query("ALTER TABLE `saiyoojyam_about` ADD COLUMN `{$colName}` {$colDef};");
                $officeAdded = true;
            }
        }
        if ($officeAdded || empty($row->office_title)) {
            $idCol = isset($row->about_id) ? 'about_id' : 'id';
            $db->table('saiyoojyam_about')->where($idCol, $row->{$idCol})->update([
                'office_subtitle' => 'Get in Touch',
                'office_title'    => 'Office Contact & Location',
                'office_address'  => 'Prathibha Layout, Second Cross Road, Block Panchayath Office Road, Kusumagiri P.O., Kakkanad, Kochi – 682030',
                'office_website'  => 'https://saiyoojyam.com',
                'office_phone'    => '8129339122 / 7034111368',
                'office_email'    => 'saiyoojyam@gmail.com',
            ]);
            $row = $db->table('saiyoojyam_about')->get()->getRow();
        }

        $baseUrl = base_url();
        if (!str_ends_with($baseUrl, '/')) {
            $baseUrl .= '/';
        }

        // Helper to format image URLs
        $formatImage = function($imageVal) use ($baseUrl) {
            if (empty($imageVal)) return '';
            if (str_starts_with($imageVal, 'http://') || str_starts_with($imageVal, 'https://')) {
                return $imageVal;
            }
            return $baseUrl . 'uploads/about/' . $imageVal;
        };

        $aboutImg = $formatImage($row->about_image ?? '');
        $missionImg = $formatImage($row->mission_image ?? '');

        $introDesc = $row->about_description ?? $row->about_desc ?? '';
        $networkDesc = $row->network_description ?? '';
        $missionDesc = $row->mission_description ?? '';
        $visionDesc = $row->vision_description ?? '';

        $intro = [
            'subtitle'    => $row->about_subtitle ?? '',
            'title'       => $row->about_title ?? '',
            'description' => strip_tags($introDesc),
            'raw_desc'    => $introDesc,
            'image'       => $aboutImg,
            'image_name'  => $row->about_image ?? '',
        ];

        $networkImages = [];
        if (!empty($row->network_images)) {
            $decoded = json_decode($row->network_images, true);
            if (is_array($decoded)) {
                foreach ($decoded as $img) {
                    $imgFilename = is_array($img) ? ($img['image'] ?? '') : $img;
                    if (!empty($imgFilename)) {
                        $networkImages[] = [
                            'image'   => $formatImage($imgFilename),
                            'name'    => is_array($img) ? ($img['name'] ?? '') : '',
                            'tagline' => is_array($img) ? ($img['tagline'] ?? '') : '',
                        ];
                    }
                }
            }
        }

        $buildingsList = [];
        if ($db->tableExists('saiyoojyam_building')) {
            $bRows = $db->table('saiyoojyam_building')
                        ->orderBy('building_id', 'ASC')
                        ->get()
                        ->getResult();
            foreach ($bRows as $b) {
                $dbSlug = strtolower(trim($b->building_slug ?? ''));
                $cleanSlug = trim(preg_replace('/^saiyoojyam[-_]/i', '', $dbSlug));
                if (!empty($cleanSlug)) {
                    $slug = $cleanSlug;
                } elseif (!empty($dbSlug)) {
                    $slug = $dbSlug;
                } else {
                    $nameLower = strtolower(trim($b->building_name ?? $b->name ?? ''));
                    $slug = preg_replace('/[^a-z0-9]+/i', '-', trim(str_replace('saiyoojyam', '', $nameLower)));
                    $slug = trim($slug, '-');
                    if (empty($slug)) {
                        $slug = 'b-' . ($b->building_id ?? $b->id);
                    }
                }

                $bImg = '';
                if (!empty($b->building_image)) {
                    $bImg = $baseUrl . 'public/uploads/buildings/' . $b->building_image;
                }
                $buildingsList[] = [
                    'id'            => (int) ($b->building_id ?? $b->id ?? 0),
                    'building_id'   => (int) ($b->building_id ?? $b->id ?? 0),
                    'name'          => $b->building_name ?? $b->name ?? '',
                    'building_name' => $b->building_name ?? $b->name ?? '',
                    'slug'          => $slug,
                    'tagline'       => $b->building_tagline ?? $b->tagline ?? '',
                    'location'      => $b->building_address ?? $b->location ?? '',
                    'image'         => $bImg,
                ];
            }
        }

        $network = [
            'subtitle'    => $row->network_subtitle ?? '',
            'title'       => $row->network_title ?? '',
            'description' => strip_tags($networkDesc),
            'raw_desc'    => $networkDesc,
            'images'      => $networkImages,
            'buildings'   => $buildingsList,
        ];

        $mission = [
            'subtitle'          => $row->mission_subtitle ?? '',
            'mission_title'     => $row->mission_title ?? '',
            'mission_desc'      => strip_tags($missionDesc),
            'raw_mission_desc'  => $missionDesc,
            'vision_title'      => $row->vision_title ?? '',
            'vision_desc'       => strip_tags($visionDesc),
            'raw_vision_desc'   => $visionDesc,
            'image'             => $missionImg,
            'image_name'        => $row->mission_image ?? '',
        ];

        // 4. Specialities
        $specItems = [];
        if (!empty($row->specialities_items)) {
            $decodedSpec = json_decode($row->specialities_items, true);
            if (is_array($decodedSpec)) {
                $specItems = $decodedSpec;
            }
        }
        $specialities = [
            'subtitle' => $row->specialities_subtitle ?? '',
            'title'    => $row->specialities_title ?? '',
            'items'    => $specItems,
        ];

        // Key Highlights & Facilities
        $highlightItems = [];
        if (!empty($row->highlights_items)) {
            $decodedHighlights = json_decode($row->highlights_items, true);
            if (is_array($decodedHighlights)) {
                foreach ($decodedHighlights as $hItem) {
                    if (!is_array($hItem)) continue;
                    $rawDetail = trim((string) ($hItem['detail'] ?? ''));
                    $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $rawDetail) ?: [])));
                    $highlightItems[] = [
                        'label'  => trim((string) ($hItem['label'] ?? '')),
                        'value'  => trim((string) ($hItem['value'] ?? '')),
                        'icon'   => trim((string) ($hItem['icon'] ?? 'Sparkles')),
                        'detail' => count($lines) <= 1 ? $rawDetail : '',
                        'items'  => count($lines) > 1 ? $lines : [],
                    ];
                }
            }
        }
        $highlights = [
            'subtitle' => $row->highlights_subtitle ?? '',
            'title'    => $row->highlights_title ?? '',
            'items'    => $highlightItems,
        ];

        // 5. Neighbourhood Facilities
        $neighbourhoodDesc = $row->neighbourhood_description ?? '';
        $landmarksRaw = $row->neighbourhood_landmarks ?? '';
        $landmarksList = [];
        if (!empty($landmarksRaw)) {
            $landmarksList = array_values(array_filter(array_map('trim', explode(',', $landmarksRaw))));
        }
        $neighbourhood = [
            'subtitle'    => $row->neighbourhood_subtitle ?? '',
            'title'       => $row->neighbourhood_title ?? '',
            'description' => strip_tags($neighbourhoodDesc),
            'raw_desc'    => $neighbourhoodDesc,
            'landmarks'   => $landmarksList,
        ];

        // Office Contact & Location
        $officeContact = [
            'subtitle' => trim((string) ($row->office_subtitle ?? '')),
            'title'    => trim((string) ($row->office_title ?? '')),
            'address'  => trim((string) ($row->office_address ?? '')),
            'website'  => trim((string) ($row->office_website ?? '')),
            'phone'    => trim((string) ($row->office_phone ?? '')),
            'email'    => trim((string) ($row->office_email ?? '')),
        ];

        // 6. Call To Action (Looking for a comfortable home in Kakkanad?)
        // Fetch WhatsApp number directly from Table: saiyoojyam_contact
        $contactWhatsapp = '';
        if ($db->tableExists('saiyoojyam_contact')) {
            $contactRow = $db->table('saiyoojyam_contact')->where('contact_id', 1)->get()->getRow();
            if (empty($contactRow)) {
                $contactRow = $db->table('saiyoojyam_contact')->get()->getRow();
            }
            if (!empty($contactRow)) {
                $num = !empty($contactRow->contact_whats_app) ? $contactRow->contact_whats_app : ($contactRow->contact_phone1 ?? '');
                if (!empty($num)) {
                    $clean = preg_replace('/[^0-9]/', '', $num);
                    if (strlen($clean) === 11 && str_starts_with($clean, '0')) {
                        $clean = substr($clean, 1);
                    }
                    if (strlen($clean) === 10) {
                        $clean = '91' . $clean;
                    }
                    $contactWhatsapp = $clean;
                }
            }
        }

        $aboutWhatsapp = !empty($contactWhatsapp) ? $contactWhatsapp : trim($row->cta_whatsapp_number ?? '');
        if (empty($aboutWhatsapp)) {
            $aboutWhatsapp = '918129339122';
        }

        $ctaImg = $formatImage($row->cta_image ?? '');
        $cta = [
            'title'                   => $row->cta_title ?? '',
            'description'             => $row->cta_description ?? '',
            'image'                   => $ctaImg,
            'image_name'              => $row->cta_image ?? '',
            'whatsapp_number'         => $aboutWhatsapp,
            'whatsapp_button_text'    => $row->cta_whatsapp_button_text ?? '',
            'secondary_button_text'   => $row->cta_secondary_button_text ?? '',
            'secondary_button_link'   => $row->cta_secondary_button_link ?? '',
        ];

        return $this->response->setJSON([
            'status' => true,
            'data'   => [
                'intro'         => $intro,
                'network'       => $network,
                'highlights'    => $highlights,
                'mission'       => $mission,
                'specialities'  => $specialities,
                'neighbourhood'  => $neighbourhood,
                'office_contact' => $officeContact,
                'cta'            => $cta,
            ],
            // Backward compatibility array
            'intro_list' => [ $intro ],
        ]);
    }
}
