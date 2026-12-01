<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WarriorSignup;

/** /admin/warriors: who asked to hear when the African Warriors deck is ready, with a CSV export. */
class WarriorSignupController extends Controller
{
    public function index()
    {
        $ready = WarriorSignup::ready();

        return view('admin.warriors.index', [
            'ready' => $ready,
            'total' => $ready ? WarriorSignup::count() : 0,
            'signups' => $ready ? WarriorSignup::latest()->latest('id')->paginate(100) : null,
        ]);
    }

    public function export()
    {
        abort_unless(WarriorSignup::ready(), 404);
        $name = 'african-warriors-signups-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['email', 'signed_up_at_utc', 'utm_source', 'utm_medium', 'utm_campaign']);
            WarriorSignup::orderBy('id')->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $row) {
                    fputcsv($out, [self::cell($row->email), $row->created_at?->copy()->utc()->format('Y-m-d H:i:s'),
                        self::cell($row->utm_source), self::cell($row->utm_medium), self::cell($row->utm_campaign)]);
                }
            });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Stops a value that starts with =, +, - or @ from running as a formula when the CSV is opened in a spreadsheet. */
    private static function cell(?string $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
