<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\V1\Admin\AuditLogResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\ExportResponder;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read-only access to the audit trail (audit_logs.view / audit_logs.export).
 * Filters: filter[user_id], filter[event], filter[auditable_type] (short model
 * name, e.g. "Invoice" or "journal_entry"), filter[auditable_id],
 * filter[date_from], filter[date_to] (Y-m-d), ?search= (or filter[search]).
 * Sorts: created_at (default -created_at), event, id.
 */
class AuditLogController extends ApiController
{
    private const int SEARCH_MAX_LENGTH = 100;

    /** GET /audit-logs */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', AuditLog::class);

        $logs = $this->query($request)
            ->with('user:id,name,email')
            ->paginate($this->perPage())
            ->withQueryString();

        return $this->paginated(AuditLogResource::collection($logs));
    }

    /** GET /audit-logs/{id} */
    public function show(AuditLog $auditLog): JsonResponse
    {
        $this->authorize('view', $auditLog);

        return $this->success(new AuditLogResource($auditLog->load('user:id,name,email')));
    }

    /** GET /audit-logs/export?format=xlsx|pdf (same filters as the list) */
    public function export(Request $request): Response
    {
        $this->authorize('export', AuditLog::class);

        $format = (string) $request->query('format', 'xlsx');

        $logs = $this->query($request)
            ->with('user:id,name,email')
            ->limit(ExportResponder::maxRows($format) + 1)
            ->get();

        $rows = $logs->map(fn (AuditLog $log): array => [
            'created_at' => $log->created_at,
            'user' => $log->user?->name ?? 'System',
            'event' => $log->event,
            'subject' => AuditLogResource::subjectLabel($log->auditable_type, $log->auditable_id),
            'changes' => implode(', ', array_keys(array_merge($log->old_values ?? [], $log->new_values ?? []))),
            'ip_address' => $log->ip_address,
        ]);

        return ExportResponder::download($format, 'Audit Logs', [
            ['key' => 'created_at', 'label' => 'Date & Time', 'format' => 'datetime'],
            ['key' => 'user', 'label' => 'User'],
            ['key' => 'event', 'label' => 'Event'],
            ['key' => 'subject', 'label' => 'Subject'],
            ['key' => 'changes', 'label' => 'Changed Fields'],
            ['key' => 'ip_address', 'label' => 'IP Address'],
        ], $rows, ['filters' => $this->appliedFilters($request)]);
    }

    private function query(Request $request): QueryBuilder
    {
        $search = mb_substr(trim((string) $request->query('search', '')), 0, self::SEARCH_MAX_LENGTH);

        return QueryBuilder::for(AuditLog::query(), $request)
            ->allowedFilters(
                AllowedFilter::exact('user_id'),
                AllowedFilter::exact('event'),
                AllowedFilter::exact('auditable_id'),
                AllowedFilter::callback('auditable_type', fn (Builder $query, mixed $value) => $query->whereIn('auditable_type', $this->morphTypes($value))),
                AllowedFilter::callback('date_from', fn (Builder $query, mixed $value) => $query->where('created_at', '>=', $this->date('date_from', $value)->startOfDay())),
                AllowedFilter::callback('date_to', fn (Builder $query, mixed $value) => $query->where('created_at', '<=', $this->date('date_to', $value)->endOfDay())),
                AllowedFilter::callback('search', fn (Builder $query, mixed $value) => $this->search($query, implode(',', (array) $value))),
            )
            ->allowedSorts('created_at', 'event', 'id')
            ->defaultSort('-created_at', '-id')
            ->when($search !== '', fn (Builder $query) => $this->search($query, $search));
    }

    private function search(Builder $query, string $term): void
    {
        $term = mb_substr(trim($term), 0, self::SEARCH_MAX_LENGTH);
        if ($term === '') {
            return;
        }

        $like = '%'.$term.'%';

        $query->where(function (Builder $query) use ($like, $term): void {
            $query->where('event', 'like', $like)
                ->orWhere('ip_address', 'like', $like)
                ->orWhere('auditable_type', 'like', $like)
                ->orWhereHas('user', fn (Builder $users) => $users->where('name', 'like', $like)->orWhere('email', 'like', $like));

            if (ctype_digit($term)) {
                $query->orWhere('auditable_id', (int) $term);
            }
        });
    }

    /**
     * Stored morph types for short names: "Invoice" / "invoice" / "journal_entry"
     * map to App\Models\{StudlyName} (and its morph-map alias when one is registered).
     *
     * @return list<string>
     */
    private function morphTypes(mixed $value): array
    {
        $types = [];

        foreach ((array) $value as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }

            if (Relation::getMorphedModel($name) !== null) {
                $types[] = $name;
            }

            $class = 'App\\Models\\'.Str::studly(class_basename(str_replace('/', '\\', $name)));
            $types[] = $class;

            $alias = array_search($class, Relation::morphMap(), true);
            if (is_string($alias)) {
                $types[] = $alias;
            }
        }

        return array_values(array_unique($types));
    }

    private function date(string $filter, mixed $value): CarbonImmutable
    {
        $date = is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            ? CarbonImmutable::createFromFormat('!Y-m-d', $value)
            : false;

        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw ValidationException::withMessages([
                "filter.{$filter}" => ['The '.str_replace('_', ' ', $filter).' filter must be a date in the format Y-m-d.'],
            ]);
        }

        return $date;
    }

    /** @return array<string, string> */
    private function appliedFilters(Request $request): array
    {
        $filters = (array) $request->query('filter', []);
        $applied = [];

        if (! empty($filters['user_id'])) {
            $ids = array_filter(array_map('intval', explode(',', (string) implode(',', (array) $filters['user_id']))));
            $applied['User'] = User::withTrashed()->whereKey($ids)->orderBy('name')->pluck('name')->implode(', ');
        }
        if (! empty($filters['event'])) {
            $applied['Event'] = implode(', ', (array) $filters['event']);
        }
        if (! empty($filters['auditable_type'])) {
            $applied['Subject type'] = Str::headline(implode(', ', (array) $filters['auditable_type']));
        }
        if (! empty($filters['auditable_id'])) {
            $applied['Subject ID'] = implode(', ', (array) $filters['auditable_id']);
        }

        $dateFormat = (string) setting('date_format', 'd M Y');
        if (! empty($filters['date_from']) && is_string($filters['date_from'])) {
            $applied['From'] = $this->date('date_from', $filters['date_from'])->format($dateFormat);
        }
        if (! empty($filters['date_to']) && is_string($filters['date_to'])) {
            $applied['To'] = $this->date('date_to', $filters['date_to'])->format($dateFormat);
        }

        $search = trim((string) $request->query('search', implode(',', (array) ($filters['search'] ?? []))));
        if ($search !== '') {
            $applied['Search'] = mb_substr($search, 0, self::SEARCH_MAX_LENGTH);
        }

        return $applied;
    }
}
