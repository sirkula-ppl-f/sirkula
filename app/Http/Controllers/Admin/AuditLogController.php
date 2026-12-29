<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ListsMasterData;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditLogQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman admin read-only untuk menelusuri log audit aksi sensitif (FR-021).
 */
class AuditLogController extends Controller
{
    use ListsMasterData;

    public function __construct(private readonly AuditLogQuery $query) {}

    public function index(Request $request): View|RedirectResponse
    {
        $options = $this->query->filterOptions();

        $search = $this->parseString($request->query('cari'), 100);
        $action = $this->parseOption($request->query('aksi'), array_keys($options['actions']));
        $target = $this->parseOption($request->query('target'), array_keys($options['targets']));
        $result = $this->parseOption($request->query('hasil'), [AuditLog::RESULT_SUCCESS, AuditLog::RESULT_REJECTED]);
        $from = $this->parseDate($request->query('dari'));
        $until = $this->parseDate($request->query('sampai'));

        if ($from !== null && $until !== null && $from > $until) {
            [$from, $until] = [$until, $from];
        }

        $filters = [
            'cari' => $search,
            'aksi' => $action,
            'target' => $target,
            'hasil' => $result,
            'dari' => $from,
            'sampai' => $until,
        ];

        $auditLogs = $this->query->paginateForAdmin([
            'search' => $search,
            'action' => $action,
            'target' => $target,
            'result' => $result,
            'from' => $from,
            'until' => $until,
        ]);

        if ($redirect = $this->redirectIfPageEmpty($request, $auditLogs)) {
            return $redirect;
        }

        return view('admin.audit-logs.index', [
            'auditLogs' => $auditLogs,
            'filters' => $filters,
            'options' => $options,
        ]);
    }

    private function parseString(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : mb_substr($trimmed, 0, $maxLength);
    }

    /**
     * @param  list<string>  $allowed
     */
    private function parseOption(mixed $value, array $allowed): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return in_array($trimmed, $allowed, true) ? $trimmed : null;
    }

    private function parseDate(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            return null;
        }

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed && $parsed->format('Y-m-d') === $value ? $value : null;
    }
}
