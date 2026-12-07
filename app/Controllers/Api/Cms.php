<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use Config\Database;

class Cms extends BaseController
{
    public function proprietor()
    {
        $this->response->setHeader('Access-Control-Allow-Origin', '*');
        $this->response->setHeader('Access-Control-Allow-Methods', 'GET, OPTIONS');
        $this->response->setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization');

        $db = Database::connect();

        // Find proprietor record in saiyoojyam_cms
        // 1. Try finding by id = 4 (default proprietor record)
        $item = $db->table('saiyoojyam_cms')->where('id', 4)->get()->getRow();

        // 2. Try by title containing 'Sasidharan' or page = 'proprietor' or page = 'Home'
        if (empty($item)) {
            $item = $db->table('saiyoojyam_cms')
                ->groupStart()
                    ->like('cms_tittle', 'Sasidharan')
                    ->orLike('page', 'proprietor')
                    ->orWhere('page', 'Home')
                ->groupEnd()
                ->get()
                ->getRow();
        }

        // 3. Fallback to first available record
        if (empty($item)) {
            $item = $db->table('saiyoojyam_cms')->get()->getRow();
        }

        if (empty($item)) {
            return $this->response->setJSON([
                'status'  => false,
                'message' => 'No CMS record found',
                'data'    => null,
            ]);
        }

        $baseUrl = base_url();
        if (!str_ends_with($baseUrl, '/')) {
            $baseUrl .= '/';
        }

        $imageUrl = '';
        $thumbUrl = '';
        if (!empty($item->cms_img)) {
            $imageUrl = $baseUrl . 'uploads/cms/' . $item->cms_img;
            $thumbUrl = $baseUrl . 'uploads/cms/thumbs/' . $item->cms_img;
        }

        return $this->response->setJSON([
            'status' => true,
            'data'   => [
                'id'          => (int) $item->id,
                'page'        => $item->page ?? '',
                'title'       => $item->cms_tittle ?? '',
                'description' => strip_tags($item->cms_desc ?? ''),
                'raw_desc'    => $item->cms_desc ?? '',
                'image'       => $imageUrl,
                'thumb'       => $thumbUrl,
                'image_name'  => $item->cms_img ?? '',
            ],
        ]);
    }

    public function index()
    {
        $this->response->setHeader('Access-Control-Allow-Origin', '*');
        $this->response->setHeader('Access-Control-Allow-Methods', 'GET, OPTIONS');
        $this->response->setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization');

        $db   = Database::connect();
        $page = $this->request->getGet('page');
        $id   = $this->request->getGet('id');

        $baseUrl = base_url();
        if (!str_ends_with($baseUrl, '/')) {
            $baseUrl .= '/';
        }

        $builder = $db->table('saiyoojyam_cms');
        if (!empty($id)) {
            $builder->where('id', (int) $id);
        }
        if (!empty($page)) {
            $builder->where('page', $page);
        }

        $items = $builder->get()->getResult();

        // Auto-seed Cancellation and Refund Policy in saiyoojyam_cms if requested and not present yet
        if (empty($items) && strcasecmp((string) $page, 'Cancellation and Refund Policy') === 0 && $db->tableExists('saiyoojyam_cms')) {
            $defaultPolicyHtml = '<p>To ensure transparency and avoid misunderstandings, all residents and parents are requested to read and understand the following cancellation and refund terms before confirming admission.</p>'
                . '<h3>1. Admission / Registration Fee</h3>'
                . '<ul>'
                . '<li>An admission fee of ₹1,000 is payable at the time of admission.</li>'
                . '<li>The admission/registration fee is strictly non-refundable and non-transferable.</li>'
                . '<li>Once admission is confirmed, cancellation of the booking will not qualify for a refund of the admission fee.</li>'
                . '</ul>'
                . '<h3>2. Booking Cancellation Before Joining</h3>'
                . '<ul>'
                . '<li>Cancellation requests must be submitted in writing to the hostel office.</li>'
                . '<li>Cancellation 15 days or more before the joining date: 100% of the advance room rent will be refunded.</li>'
                . '<li>Cancellation 7–14 days before the joining date: 50% of the advance room rent will be refunded.</li>'
                . '<li>Cancellation less than 7 days before the joining date: No refund of the advance room rent.</li>'
                . '<li>The admission fee remains non-refundable in all cases.</li>'
                . '</ul>'
                . '<h3>3. Cancellation After Joining</h3>'
                . '<ul>'
                . '<li>Residents must provide a minimum of 30 days\' written notice before vacating the hostel.</li>'
                . '<li>Rent paid for the current month is non-refundable.</li>'
                . '<li>No refund will be provided for unused days if a resident vacates without completing the required notice period.</li>'
                . '<li>Any outstanding rent or other dues must be cleared before vacating.</li>'
                . '</ul>'
                . '<h3>4. Security Deposit Refund</h3>'
                . '<ul>'
                . '<li>The security deposit (CD) is refundable, subject to clearance of all outstanding dues.</li>'
                . '<li>Any charges for damages, lost keys, unpaid bills or other legitimate deductions will be adjusted against the deposit.</li>'
                . '<li>The remaining balance will be refunded within 15 working days after completing the vacating formalities.</li>'
                . '<li>The security deposit cannot be adjusted against monthly rent without prior management approval.</li>'
                . '</ul>'
                . '<h3>5. Temporary Absence</h3>'
                . '<ul>'
                . '<li>No refund or rent adjustment will be provided for temporary absence due to holidays, personal travel, examinations or other reasons.</li>'
                . '</ul>'
                . '<h3>6. Hostel-Initiated Cancellation</h3>'
                . '<ul>'
                . '<li>If the hostel management is unable to provide the confirmed accommodation, the applicable unused advance rent will be refunded.</li>'
                . '<li>Any refund will be processed after verification by the management.</li>'
                . '</ul>'
                . '<h3>7. Refund Processing</h3>'
                . '<ul>'
                . '<li>All cancellation and refund requests must be submitted to the hostel office.</li>'
                . '<li>Approved refunds will be transferred to the resident\'s registered bank account.</li>'
                . '<li>Refund processing may take up to 15 working days after approval and completion of clearance formalities.</li>'
                . '</ul>'
                . '<h3>8. Management\'s Decision</h3>'
                . '<ul>'
                . '<li>All refund requests will be reviewed according to the above policy.</li>'
                . '<li>Any exceptional circumstances will be considered by the management in accordance with applicable laws.</li>'
                . '</ul>'
                . '<p>By confirming admission, residents and parents acknowledge and agree to the above cancellation and refund policy.</p>';

            $db->table('saiyoojyam_cms')->insert([
                'page'       => 'Cancellation and Refund Policy',
                'cms_type'   => 0,
                'cms_tittle' => 'Cancellation and Refund Policy',
                'cms_desc'   => $defaultPolicyHtml,
                'cms_img'    => '',
            ]);

            $items = $db->table('saiyoojyam_cms')->where('page', 'Cancellation and Refund Policy')->get()->getResult();
        }

        $data = [];
        if (!empty($items)) {
            foreach ($items as $item) {
                $imageUrl = '';
                $thumbUrl = '';
                if (!empty($item->cms_img)) {
                    $imageUrl = $baseUrl . 'uploads/cms/' . $item->cms_img;
                    $thumbUrl = $baseUrl . 'uploads/cms/thumbs/' . $item->cms_img;
                }

                $data[] = [
                    'id'          => (int) $item->id,
                    'page'        => $item->page ?? '',
                    'title'       => $item->cms_tittle ?? '',
                    'description' => strip_tags($item->cms_desc ?? ''),
                    'raw_desc'    => $item->cms_desc ?? '',
                    'image'       => $imageUrl,
                    'thumb'       => $thumbUrl,
                    'image_name'  => $item->cms_img ?? '',
                ];
            }
        }

        return $this->response->setJSON([
            'status' => true,
            'count'  => count($data),
            'data'   => $data,
        ]);
    }
}
