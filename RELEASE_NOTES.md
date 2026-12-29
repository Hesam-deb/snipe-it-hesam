# Release notes

Versions of this unofficial Snipe-IT. Snipe-IT's own changes are in [its releases](https://github.com/grokability/snipe-it/releases).

## v8.8.7-hesam.3 (not released yet)

**New**

- **Jalali calendar.** Choose a Jalali format under **Admin Settings > Localization** and every date in the app becomes Jalali: lists, forms, reports and the calendar page, which shows real Jalali months. Forms get a Jalali date picker, and you can also type the date.
- **Both calendars at once.** Two of the formats show the Gregorian date after the Jalali one, like `1405/10/08 (2026/12/29)`. The date picker and the month view of the calendar page then show both day numbers.
- **Persian rewritten.** About 1,700 texts were corrected or translated. Checkout, check-in, license and permission now each have one clear word.
- **Right-to-left layout.** The menu, columns, forms, tables and arrows are mirrored in Persian, Arabic and Hebrew.
- **Vazirmatn** is the default font in every language. It ships with the app, so nothing loads from the internet.
- CSV imports accept Jalali dates.

**Macros**

- A new settings page, with a tile in the admin settings: one card per macro and a live preview of its button.
- New steps: move the asset to a location, and complete its open maintenance, for a "back from repair" button.
- For each macro: button color and order, the categories it shows on, a default workshop, which questions it asks, and whether the maintenance, the label or the asset opens afterwards.
- The confirmation lists what the macro will do. Existing macros keep working.

**Repair label**

- A macro that opens a maintenance now asks for the fault, workshop, date sent and way of sending first, so the label is filled in.
- Every field name can be changed, on the design page and on the print page.
- A6 labels can be printed on A4: four copies on one sheet, with lines to cut along.
- Long fault notes shrink a little to stay on one page. The print page warns when the text still does not fit, or when the contact phone is empty.

**Fixed**

- In Persian, tables such as the asset list and the recent activity stayed empty, because line breaks in the shipped translation stopped the page scripts.
- Some Persian messages had lost the name or number they should show.

**Also new since v8.8.7-hesam.1**

- Asset macros, a logo and stamp for document templates, and more options for the repair label.

**Good to know**

- The database and the raw API values stay Gregorian, so other programs keep working. The `formatted` values in the API, and CSV exports, follow the format you choose.
- The date format is one setting for the whole site, not per user.
- The search box above the lists still finds Gregorian dates only.
- For a week that starts on Saturday, set **Day the Week Starts On** on the same page.

**Updating:** back up the database and the uploaded files first. Nothing changes on screen until you choose a Jalali format or Persian, except the font and the macros page.

## v8.8.7-hesam.1

Handover forms and repair workshop labels. See the [release](https://github.com/Hesam-deb/snipe-it-hesam/releases/tag/v8.8.7-hesam.1).
