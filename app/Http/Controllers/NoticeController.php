<?php
namespace App\Http\Controllers;
use App\Models\Notice;
use App\Models\Student;
use App\Services\MadrasaRoles;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class NoticeController extends Controller
{
    private function currentMadrasaId(): ?int
    {
        return app()->bound('current_madrasa_id') ? app('current_madrasa_id') : null;
    }
    private function isPrincipal(Request $r): bool
    {
        return $r->user()->roleIn($this->currentMadrasaId()) === 'madrasa_admin';
    }
    private function canPost(Request $r): bool
    {
        return $r->user()->is_super_admin || $this->isPrincipal($r)
            || $r->user()->can('notices.manage');
    }

    public function index(Request $request)
    {
        $madrasaId = $this->currentMadrasaId();
        abort_unless($madrasaId || $request->user()->is_super_admin, 403, 'আগে একটি মাদ্রাসা বেছে নিন।');
        // Principal/super admin manage: they also see expired notices of
        // their own scope so they can delete/renew them.
        $manage = $this->canPost($request);
        $notices = Notice::visibleTo($request->user(), $madrasaId, $manage)
            ->with('author:id,name')
            ->orderByDesc('is_pinned')->latest('id')->get();
        $classes = $madrasaId ? Student::select('department', 'class_name')
            ->whereNotNull('class_name')->distinct()
            ->orderBy('department')->orderBy('class_name')->get() : collect();
        return Inertia::render('Notices', [
            'notices' => $notices->map->toApi(),
            'can_post' => $manage,
            'is_super_admin' => (bool) $request->user()->is_super_admin,
            'classes' => $classes,
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->canPost($request), 403, 'নোটিশ শুধু মাদ্রাসা প্রধান দিতে পারেন।');
        $data = $request->validate([
            'title' => 'required|string|max:200',
            'body' => 'required|string|max:5000',
            'audience' => ['required', Rule::in(['all', 'guardians', 'teachers', 'class'])],
            'department' => 'nullable|in:hifz,kitab,alia,nurani',
            'class_name' => 'nullable|string|max:100',
            'is_pinned' => 'boolean',
            'expires_on' => 'nullable|date|after_or_equal:today',
            'scope' => 'nullable|in:madrasa,global',
            'idempotency_key' => 'nullable|string|max:100',
        ]);
        if ($data['audience'] === 'class') {
            abort_unless(!empty($data['department']), 422, 'শ্রেণির নোটিশে বিভাগ বেছে নিতে হবে।');
        } else {
            $data['department'] = null; $data['class_name'] = null;
        }
        $global = ($data['scope'] ?? 'madrasa') === 'global';
        if ($global) {
            abort_unless($request->user()->is_super_admin, 403, 'সব মাদ্রাসার নোটিশ শুধু সুপার অ্যাডমিন দিতে পারেন।');
            $madrasaId = null;
        } else {
            $madrasaId = $this->currentMadrasaId();
            abort_unless($madrasaId, 403, 'আগে একটি মাদ্রাসা বেছে নিন।');
        }
        // Idempotent: double submit with same key creates one notice.
        if (!empty($data['idempotency_key'])) {
            $existing = Notice::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                abort_unless($existing->created_by === $request->user()->id
                    && $existing->madrasa_id === $madrasaId, 422, 'একই কী দিয়ে অন্য নোটিশ আছে।');
                return back()->with('success', 'নোটিশ আগেই দেওয়া হয়েছে।');
            }
        }
        $notice = Notice::create([
            'madrasa_id' => $madrasaId,
            'created_by' => $request->user()->id,
            'title' => trim($data['title']), 'body' => trim($data['body']),
            'audience' => $data['audience'],
            'department' => $data['department'] ?? null,
            'class_name' => isset($data['class_name']) && trim($data['class_name']) !== '' ? trim($data['class_name']) : null,
            'is_pinned' => (bool) ($data['is_pinned'] ?? false),
            'expires_on' => $data['expires_on'] ?? null,
            'idempotency_key' => $data['idempotency_key'] ?? null,
        ]);
        MadrasaRoles::audit($madrasaId, $request->user()->id, 'notice.created',
            ['id' => $notice->id, 'audience' => $notice->audience, 'global' => $global]);
        return back()->with('success', 'নোটিশ দেওয়া হয়েছে।');
    }

    public function destroy(Request $request, Notice $notice)
    {
        abort_unless($this->canPost($request), 403, 'নোটিশ শুধু মাদ্রাসা প্রধান মুছতে পারেন।');
        // Route binding runs before tenant middleware: enforce scope.
        if ($notice->madrasa_id === null) {
            abort_unless($request->user()->is_super_admin, 404);
        } else {
            abort_unless($notice->madrasa_id === $this->currentMadrasaId(), 404);
        }
        MadrasaRoles::audit($notice->madrasa_id, $request->user()->id, 'notice.deleted', ['id' => $notice->id]);
        $notice->delete();
        return back()->with('success', 'নোটিশ মুছে ফেলা হয়েছে।');
    }
}
