<?php

namespace App\Http\Controllers\Api\V1\Accounting;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\V1\Accounting\AccountOptionsRequest;
use App\Http\Requests\Api\V1\Accounting\AccountTreeRequest;
use App\Http\Requests\Api\V1\Accounting\IndexAccountsRequest;
use App\Http\Requests\Api\V1\Accounting\StoreAccountRequest;
use App\Http\Requests\Api\V1\Accounting\UpdateAccountRequest;
use App\Http\Resources\V1\Accounting\AccountOptionResource;
use App\Http\Resources\V1\Accounting\AccountResource;
use App\Models\Account;
use App\Services\Accounting\AccountService;
use Illuminate\Http\JsonResponse;

/** Chart of accounts (docs/ARCHITECTURE.md §7.5): CRUD, tree and select options. */
class AccountController extends ApiController
{
    public function __construct(private readonly AccountService $accounts) {}

    /** GET /accounts?search=&filter[type|sub_type|parent_id|is_group|is_active|is_system]=&sort=&per_page= */
    public function index(IndexAccountsRequest $request): JsonResponse
    {
        $this->authorize('viewAny', Account::class);

        $accounts = $this->accounts->paginate($request->string('search')->trim()->toString(), $this->perPage());

        return $this->paginated(AccountResource::collection($accounts));
    }

    /** GET /accounts/tree?with_balances=1&as_of=Y-m-d&include_inactive=0 */
    public function tree(AccountTreeRequest $request): JsonResponse
    {
        $this->authorize('viewAny', Account::class);

        return $this->success(
            $this->accounts->tree($request->withBalances(), $request->asOf(), $request->includeInactive()),
            null,
            200,
            $request->withBalances() ? ['as_of' => $request->asOf() ?? today()->toDateString()] : [],
        );
    }

    /** GET /accounts/options?search=&postable=1&cash_like=1&type=&sub_type=&is_group= */
    public function options(AccountOptionsRequest $request): JsonResponse
    {
        $this->authorize('options', Account::class);

        return $this->success(
            $this->accounts->options($request->filters())->toBase()->map(fn (Account $account) => new AccountOptionResource($account)),
        );
    }

    /** POST /accounts */
    public function store(StoreAccountRequest $request): JsonResponse
    {
        $this->authorize('create', Account::class);

        $account = $this->accounts->create($request->accountData());

        return $this->created(new AccountResource($account), 'Account created successfully.');
    }

    /** GET /accounts/{account} — includes the current ledger balance (normal side). */
    public function show(Account $account): JsonResponse
    {
        $this->authorize('view', $account);

        $account->load('parent:id,code,name')->loadCount(['children', 'lines']);

        return $this->success((new AccountResource($account))->withBalance($this->accounts->balance($account)));
    }

    /** PUT /accounts/{account} */
    public function update(UpdateAccountRequest $request, Account $account): JsonResponse
    {
        $this->authorize('update', $account);

        $account = $this->accounts->update($account, $request->accountData());

        return $this->success(new AccountResource($account), 'Account updated successfully.');
    }

    /** DELETE /accounts/{account} — unused, non-system accounts only (409 otherwise). */
    public function destroy(Account $account): JsonResponse
    {
        $this->authorize('delete', $account);

        $this->accounts->delete($account);

        return $this->message('Account deleted.');
    }
}
