# Money is stored as integer minor units in the property's currency

Base prices and nightly rates are stored as non-negative integers in the minor unit of the property's currency (kopiykas for UAH, yen for JPY, fils for KWD). The currency lives only on the property and is not repeated on any row; the number of decimal places comes from ICU via `ext-intl`, which Filament already requires. Integer arithmetic keeps the reservation total (nightly rate times nights) exact with no rounding, and works for currencies with 0, 2 or 3 decimal places alike.

## Considered options

- **`decimal(12,2)` columns.** Familiar, but Eloquent returns strings, arithmetic needs bcmath, and three-decimal currencies do not fit (while `decimal(12,3)` invents fractions for JPY).
- **A money library (`brick/money`, `moneyphp/money`).** Type-safe, but a new runtime dependency for every host app, for what is formatting, parsing and one multiplication. A small value object of our own covers it.

## Consequences

- Stored amounts are meaningless without the property's currency, which is why the currency can no longer change once any reservation exists. Otherwise existing reservations would silently change their meaning.
- Filament inputs and columns convert between minor units and display values through the one helper; nothing else formats money.
- A nightly rate given to the PHP API must be a whole number. Casting would silently store "1234.56" as 1234, that is 12.34 instead of 1234.56.
- The currency list is every ISO 4217 code ICU knows, including historical and fund codes: ICU offers no portable "currently in circulation" flag, and filtering by code prefix would drop real currencies (XOF, XAF, XCD, XPF). A host that wants a shorter list replaces the property model and its validation rules (ADR-0002).
