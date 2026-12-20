<?php

namespace App\Services\Procurement;

use App\Models\Approval;
use App\Models\Attachment;
use App\Models\ProcurementAssignment;
use App\Models\PurchaseRequestItem;
use App\Models\User;
use App\Services\Documents\AttachmentService;
use App\Services\SettingsService;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Rahbar topshiriq xati (PDF). Imzo tasviri qo‘yilmaydi — tasdiqlash faktlari matn ko‘rinishida
 * (kim, qachon) beriladi; rasmiy imzo qog‘oz nusxada yoki keyinchalik ERI orqali qo‘yiladi.
 */
class AssignmentLetterService
{
    public const DOCUMENT_TYPE = 'assignment_letter';

    public function __construct(
        private readonly SettingsService $settings,
        private readonly AttachmentService $attachments,
    ) {}

    public function generate(ProcurementAssignment $assignment, User $user): Attachment
    {
        $pdf = Pdf::setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true])
            ->loadView('pdf.assignment-letter', $this->data($assignment))
            ->setPaper('a4');

        return $this->attachments->storeGenerated(
            $assignment,
            $pdf->output(),
            'topshiriq-xati-'.$assignment->number.'.pdf',
            'application/pdf',
            self::DOCUMENT_TYPE,
            __('Topshiriq xati :number', ['number' => $assignment->number]),
            $user,
        );
    }

    public function current(ProcurementAssignment $assignment): ?Attachment
    {
        return Attachment::query()
            ->where('attachable_type', $assignment->getMorphClass())
            ->where('attachable_id', $assignment->id)
            ->where('document_type', self::DOCUMENT_TYPE)
            ->where('is_current', true)
            ->latest('id')
            ->first();
    }

    /** @return array<string, mixed> */
    private function data(ProcurementAssignment $assignment): array
    {
        $assignment->loadMissing(['sscOrganization', 'request.organization', 'request.department', 'request.requester', 'request.annualPlan']);
        $request = $assignment->request;
        $items = PurchaseRequestItem::query()->with('unit')->where('purchase_request_id', $request->id)->orderBy('id')->get();
        $approvals = Approval::query()->with('user')
            ->where('approvable_type', $request->getMorphClass())
            ->where('approvable_id', $request->id)
            ->where('decision', 'approved')
            ->orderBy('id')
            ->get()
            ->keyBy('stage'); // har bosqichning oxirgi tasdig‘i

        return [
            'assignment' => $assignment,
            'request' => $request,
            'items' => $items,
            'approvals' => $approvals,
            'stages' => Approval::STAGES,
            'company' => [
                'name' => $this->settings->get('company.name'),
                'address' => $this->settings->get('company.address'),
                'tin' => $this->settings->get('company.tin'),
                'phone' => $this->settings->get('company.phone'),
                'email' => $this->settings->get('company.email'),
            ],
            'director' => [
                'name' => $this->settings->get('director.name'),
                'position' => $this->settings->get('director.position'),
            ],
            'tz' => 'Asia/Tashkent',
        ];
    }
}
