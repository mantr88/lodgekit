# Where Lodgekit deliberately departs from Filament's defaults

Each of these looks like an oversight or an over-complication and is neither.

- **The unit field accepts every unit of the chosen room type on submit**, not only the free ones it offers. Filament would otherwise answer "The selected unit is invalid" when someone else took the unit after the form was opened; instead the overbooking guard (ADR-0003) gives the real reason. Until a room type is chosen, Filament's own check against the options applies.
- **The reservation form asks whether there is a saved reservation, not which operation runs**, to tell an edit from a new booking. Filament builds the operation of a modal from the names of all mounted actions, so a create action with its own name, or one nested in another action, is not `create` to `visibleOn()` or `$operation`.
- **Reservation action names carry a `reservation_` prefix**, so that none clashes with Filament's own, such as the modal's cancel. The Cancel action also relabels the dismiss button, which would otherwise read "Cancel" too.
- **A stale reservation action is explained.** A reservation can change under an open page. Filament then refuses to mount the now-hidden action silently and re-renders, so pages and tables with these actions add a notification.
- **A flag column's state is `true` or `null`**, never `false`: Filament renders a badge for any non-blank state.
- **The daily operations views are one resource registered once per view** (Filament 5 resource configurations), so each view has its own route, label and query, and each navigation item needs its own key.
