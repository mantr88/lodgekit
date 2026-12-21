# The property is remembered for the length of one request

`Lodgekit::findProperty()` reads the property once per request, queue job or console command and hands every later caller a copy of it. A list page formats money and action timestamps per cell, and each of those needs the property's currency or time zone; without this, the number of `properties` queries grew with the number of rows. The property is a singleton per install, so one query is enough.

The remembered property lives in `Lodgekit\Support\CurrentProperty`, bound with `scoped()` in the service provider. Octane drops scoped instances between requests and the queue worker between jobs, so a long-lived process never keeps a stale property. The `Property` model forgets it whenever it is saved or deleted, which covers `Lodgekit::updateProperty()`, the Property page, and the demo data command.

## Considered options

- **A static property on `Lodgekit`.** Smallest change, but it survives across requests in Octane and queue workers, so it would need its own reset hooks.
- **Passing the currency and time zone into `Money` and the action presenter.** Explicit, but every caller that renders a list has to carry the property, and the next cell that forgets to is another N+1.

## Consequences

- A missing property is never remembered. `Lodgekit::createProperty()` and the install flow keep seeing "not configured" until the row exists.
- Callers get a clone: editing the model they got (without saving) does not change what the next caller reads.
- A change that bypasses the model events is not seen until the next request: `DB::table('properties')->update(...)`, `Property::query()->delete()`, `saveQuietly()`, `Model::withoutEvents()`, `increment()` and `decrement()`. Code that does this on purpose, such as a test, calls `CurrentProperty::forget()`.
- A read inside a database transaction remembers the uncommitted row. If the transaction rolls back, the next read in the same request still sees it. Nothing in the package does this; a host that does can call `CurrentProperty::forget()` after the rollback.
- A host model that overrides `booted()` without calling `parent::booted()` loses the hooks that forget the property, as it loses the one that fixes the primary key.
- The remembered model class follows the model map: if `lodgekit.models.property` changes, the property is read again.
