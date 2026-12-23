# Model labels are lower case and titles use sentence case

Filament puts model labels inside phrases ("New :label") and capitalises every word where it wants a title. English sentence case and Ukrainian do not, so resources write their model labels in lower case and capitalise only the first letter for titles (`HasSentenceCaseLabels`). A singular label there follows a verb ("Create room type"); a plural one stands alone ("Room types").

## Consequences

- Filament's "Create :label" cannot decline the label, which Ukrainian needs for a guest ("гостя", not "гість"), so that page title is translated whole.
- Labels that staff or the host set on the daily operations views are shown as written. A view has no single-record pages, so its singular label is deliberately its plural one.
