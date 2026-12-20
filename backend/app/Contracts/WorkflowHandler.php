<?php

namespace App\Contracts;

use App\Models\User;
use App\Models\WorkflowTransition;
use Illuminate\Database\Eloquent\Model;

/**
 * Har bir workflow obyekti (talabnoma, xarid so‘rovi) uchun biznes qoidalari.
 * Status o‘zgarishining o‘zi faqat WorkflowService orqali bajariladi.
 */
interface WorkflowHandler
{
    /** workflow_transitions.entity qiymati. */
    public function entity(): string;

    public function currentStatus(Model $subject): string;

    public function setStatus(Model $subject, string $status): void;

    /** Permissiondan tashqari kontekst ruxsati (scope, bo‘lim, mas’ul shaxs). */
    public function authorize(User $user, Model $subject, WorkflowTransition $transition): bool;

    /** Biznes qoidalari tekshiruvi; buzilsa BusinessRuleException tashlaydi. */
    public function validate(Model $subject, WorkflowTransition $transition, User $user, array $input): void;

    /** Status o‘zgargandan keyingi yon ta’sirlar — shu tranzaksiya ichida. */
    public function apply(Model $subject, WorkflowTransition $transition, User $user, array $input): void;

    /** approvals jadvaliga yoziladigan bosqich kodi (approve/return/reject uchun) yoki null. */
    public function approvalStage(Model $subject, WorkflowTransition $transition): ?string;

    /**
     * O‘tishdan keyin shu tranzaksiyada avtomatik bajariladigan tizim amali (masalan, rahbar
     * tasdig‘idan so‘ng «SSCga yuborish») yoki null. Tizim amali ruxsat tekshiruvisiz bajariladi.
     */
    public function followUp(Model $subject, WorkflowTransition $transition): ?string;

    /** Timeline uchun asosiy hujjat (odatda obyektning o‘zi). */
    public function context(Model $subject): Model;
}
