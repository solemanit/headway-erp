<?php

namespace App\Http\Requests\Api\V1\Accounting;

/**
 * PUT /api/v1/accounts/{account} — same fields as creation (the code stays
 * unique, ignoring the account itself). System accounts may only change their
 * name, description and active flag (AccountService answers 409 otherwise).
 */
class UpdateAccountRequest extends StoreAccountRequest {}
