package io.github.snipescan

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowLeft
import androidx.compose.material.icons.automirrored.filled.KeyboardArrowRight
import androidx.compose.material.icons.filled.CalendarMonth
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringArrayResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import org.json.JSONObject
import java.time.LocalDate
import java.time.Month
import java.time.temporal.ChronoUnit
import java.time.format.TextStyle

enum class Dates(val title: Int) { SITE(R.string.dates_site), JALALI(R.string.dates_jalali), GREGORIAN(R.string.dates_gregorian), BOTH(R.string.dates_both) }

/** How dates are written, chosen in the settings. */
var dateStyle by mutableStateOf(Dates.SITE)

/** Whether the site itself writes Jalali dates, seen from the dates it sends. */
@Volatile var siteIsJalali = false

/** Whether dates are typed and picked in the Jalali calendar. */
val typeJalali get() = dateStyle == Dates.JALALI || dateStyle == Dates.BOTH || dateStyle == Dates.SITE && siteIsJalali

/** Dates come as {date|datetime, formatted}; "formatted" is in the calendar the site uses. */
fun JSONObject.date(key: String): String {
    val d = obj(key) ?: return ""
    val iso = d.str("datetime").ifEmpty { d.str("date") }
    val site = d.str("formatted")
    if (iso.length >= 10) jalali(iso.take(10))?.let { siteIsJalali = it.take(4) in latinDigits(site) }
    return shownDate(iso, site)
}

/** 2026-12-29 13:28:15 the way the settings say, or [site] if they leave it to the site. Other texts stay as they are. */
fun shownDate(iso: String, site: String = iso): String {
    val (day, time) = Regex("(\\d{4}-\\d{2}-\\d{2})(?:[ T](\\d{2}:\\d{2})(?::\\d{2}.*)?)?").matchEntire(iso)?.destructured ?: return site
    val j = jalali(day) ?: return site
    val text = when (dateStyle) { Dates.SITE -> return site; Dates.JALALI -> j; Dates.GREGORIAN -> day; Dates.BOTH -> "$j ($day)" }
    return if (time.isEmpty() || time == "00:00") text else "$text $time"
}

/** What stands in a field for a saved date. */
fun typedDate(iso: String) = if (typeJalali) jalali(iso) ?: iso else iso

/** 2026-12-29 as 1405/10/08. The other way round is [isoDate]. Null for what is no date, or too old to be one of an asset. */
fun jalali(iso: String): String? {
    val g = runCatching { LocalDate.parse(iso) }.getOrNull()?.takeIf { it.year in 1700..2600 } ?: return null
    // Every Jalali year starts between 19 and 22 March, so one of two years holds the day.
    val year = (g.year - 621).let { y -> if (g < firstDay(y, 1)) y - 1 else y }
    val day = ChronoUnit.DAYS.between(firstDay(year, 1), g).toInt()
    val (m, d) = if (day < 186) day / 31 + 1 to day % 31 + 1 else (day - 186) / 30 + 7 to (day - 186) % 30 + 1
    return "%04d/%02d/%02d".format(java.util.Locale.ROOT, year, m, d)
}

/** The first day of a month of either calendar; [isoDate] tells them apart by the year. */
private fun firstDay(year: Int, month: Int): LocalDate = LocalDate.parse(isoDate("$year/$month/1"))

/** The days of a month of either calendar. */
fun daysOf(year: Int, month: Int): List<LocalDate> {
    val first = firstDay(year, month)
    val next = if (month == 12) firstDay(year + 1, 1) else firstDay(year, month + 1)
    return (0 until ChronoUnit.DAYS.between(first, next)).map { first.plusDays(it) }
}

/** A date typed in either calendar, or picked. Under it stands the date that will be saved. [saved] is what the server has, as 2026-12-29. */
@Composable
fun DateField(label: String, value: String, saved: String = "", onChange: (String) -> Unit) {
    val iso = isoDate(value)
    val changed = value != saved && value.isNotBlank()
    var picking by remember { mutableStateOf(false) }
    OutlinedTextField(if (value == saved) typedDate(value) else value, onChange, Modifier.fillMaxWidth(), label = { Text(label) }, singleLine = true, shape = Rounded, colors = fieldColors(), isError = changed && iso == null,
        trailingIcon = { IconButton({ picking = true }) { Icon(Icons.Default.CalendarMonth, t(R.string.pick_date)) } },
        placeholder = { Text("1405/10/08 · 2026-12-29") }, supportingText = { if (changed) Text(iso ?: t(R.string.bad_date)) })
    if (picking) MonthDialog(iso?.let(LocalDate::parse), { picking = false }) { onChange(typedDate(it.toString())); picking = false }
}

@Composable
private fun MonthDialog(chosen: LocalDate?, onClose: () -> Unit, onPick: (LocalDate) -> Unit) {
    val jalali = typeJalali
    val today = LocalDate.now()
    // Year and month as one number, so that going back from the first month needs no special case.
    fun monthOf(day: LocalDate) = (if (jalali) jalali(day.toString())!! else day.toString()).split('/', '-').let { it[0].toInt() * 12 + it[1].toInt() - 1 }
    var shown by remember { mutableIntStateOf(monthOf(chosen?.takeIf { it.year in 1700..2600 } ?: today)) }
    val year = shown / 12
    val month = shown % 12 + 1
    val locale = LocalContext.current.resources.configuration.locales[0]
    val number = { n: Int -> String.format(locale, "%d", n) }
    val name = if (jalali) stringArrayResource(R.array.jalali_months)[month - 1] else Month.of(month).getDisplayName(TextStyle.FULL_STANDALONE, locale)
    val days = daysOf(year, month)
    // The week starts on Saturday in one calendar and on Monday in the other.
    val before = if (jalali) (days[0].dayOfWeek.value + 1) % 7 else days[0].dayOfWeek.value - 1
    AlertDialog(onClose, title = {
        Row(verticalAlignment = Alignment.CenterVertically) {
            IconButton({ shown-- }) { Icon(Icons.AutoMirrored.Filled.KeyboardArrowLeft, t(R.string.previous_month)) }
            Text("$name ${number(year)}", Modifier.weight(1f), style = MaterialTheme.typography.titleMedium, textAlign = TextAlign.Center)
            IconButton({ shown++ }) { Icon(Icons.AutoMirrored.Filled.KeyboardArrowRight, t(R.string.next_month)) }
        }
    }, text = {
        Column {
            Row { (0..6).forEach { i ->
                val day = days[0].plusDays((i - before).toLong()).dayOfWeek
                Text(day.getDisplayName(TextStyle.NARROW_STANDALONE, locale), Modifier.weight(1f), textAlign = TextAlign.Center, style = MaterialTheme.typography.labelMedium)
            } }
            // Always six weeks, so the arrows stay in place.
            (0..5).forEach { week -> Row { (0..6).forEach { i ->
                val day = days.getOrNull(week * 7 + i - before)
                val on = day != null && day == chosen
                val full = day?.let { typedDate(it.toString()) }.orEmpty()
                Box(Modifier.weight(1f).height(42.dp).clip(CircleShape).background(if (on) MaterialTheme.colorScheme.primary else Color.Transparent)
                    .then(if (day == null) Modifier else Modifier.clickable(role = Role.Button) { onPick(day) }.semantics { contentDescription = full; selected = on }), Alignment.Center) {
                    if (day != null) Text(number(week * 7 + i - before + 1), style = if (day == today) MaterialTheme.typography.titleMedium else MaterialTheme.typography.bodyMedium,
                        color = if (on) MaterialTheme.colorScheme.onPrimary else if (day == today) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurface)
                }
            } } }
            Row(Modifier.fillMaxWidth(), Arrangement.SpaceBetween) {
                TextButton({ shown -= 12 }) { Text(number(year - 1)) }
                TextButton({ shown += 12 }) { Text(number(year + 1)) }
            }
        }
    }, confirmButton = { TextButton({ onPick(today) }) { Text(t(R.string.today)) } }, dismissButton = { TextButton(onClose) { Text(t(R.string.close)) } })
}
