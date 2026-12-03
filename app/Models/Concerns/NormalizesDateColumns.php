<?php

namespace App\Models\Concerns;

/**
 * Stores attributes cast as `date` / `immutable_date` as plain `Y-m-d` strings.
 *
 * Eloquent's default date handling writes `Y-m-d H:i:s` for date casts. MySQL
 * truncates that to `Y-m-d` in a DATE column, but SQLite keeps the full string,
 * so on SQLite `where('invoice_date', '<=', '2026-12-31')` or
 * `whereBetween('payment_date', [$from, $to])` would silently skip rows dated on
 * the boundary day, and unique indexes containing a date (attendance per day)
 * would not match rows written as `Y-m-d`. Normalizing to `Y-m-d` makes SQLite
 * behave exactly like MySQL: always bind DATE columns as `Y-m-d` strings
 * (e.g. `$date->toDateString()`), or use `whereDate()`.
 */
trait NormalizesDateColumns
{
    /**
     * @param  string  $key
     * @param  mixed  $value
     * @return mixed
     */
    public function setAttribute($key, $value)
    {
        parent::setAttribute($key, $value);

        if ($value !== null && $value !== '' && $this->hasCast($key, ['date', 'immutable_date'])) {
            $this->attributes[$key] = $this->asDate($this->attributes[$key])->format('Y-m-d');
        }

        return $this;
    }
}
