<?php

namespace App\Http\Controllers\Manage;

use App\Enums\Reminder\ReminderType;
use App\Http\Controllers\Controller;
use App\Models\Reminder;
use App\Services\Manage\ReminderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReminderController extends Controller
{
    /**
     * @param ReminderService $reminderService
     */
    public function __construct(protected ReminderService $reminderService) {}

    /**
     * Nhật ký nhắc đã gửi.
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request)
    {
        $filters = [
            'type' => in_array($request->query('type'), array_column(ReminderType::cases(), 'value'), true) ? $request->query('type') : null,
            'status' => in_array($request->query('status'), [Reminder::STATUS_SENT, Reminder::STATUS_FAILED], true) ? $request->query('status') : null
        ];

        return view('manage.reminders.index', [
            'reminders' => $this->reminderService->getLog($filters),
            'filters' => $filters
        ]);
    }

    /**
     * Quét và gửi ngay (an toàn khi bấm nhiều lần: nhắc đã gửi không gửi lại).
     *
     * @return RedirectResponse
     */
    public function run()
    {
        // 1. Gọi Service quét và gửi
        $result = $this->reminderService->run();

        // 2. Phản hồi
        return back()->with($result['failed'] > 0 ? 'error' : 'success', $this->reminderService->summarize($result));
    }
}
