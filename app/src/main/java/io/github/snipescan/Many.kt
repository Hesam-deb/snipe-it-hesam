package io.github.snipescan

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.launch
import org.json.JSONArray
import org.json.JSONObject

/** A device of a batch that is not on the server yet. [closed] when the person said it has no other code. */
data class NewRow(val tag: String = "", val serial: String = "", val closed: Boolean = false) {
    val isOpen get() = !closed && (tag.isEmpty() || serial.isEmpty())
}

/**
 * The rows after a scan, or null if the code is in the list already. The last row takes what it still lacks, so
 * tag and serial may come in either order. A second code of the same kind starts a new row and leaves the first
 * one visibly incomplete, instead of shifting every serial after it by one device.
 */
fun placeCode(rows: List<NewRow>, code: String, isTag: Boolean?): List<NewRow>? {
    if (rows.any { it.tag.equals(code, true) || it.serial.equals(code, true) }) return null
    val last = rows.lastOrNull()?.takeIf { it.isOpen }
    val asTag = isTag ?: (last == null || last.tag.isEmpty())
    val fits = last != null && (if (asTag) last.tag else last.serial).isEmpty()
    val row = (if (fits) last!! else NewRow()).let { if (asTag) it.copy(tag = code) else it.copy(serial = code) }
    return (if (fits) rows.dropLast(1) else rows) + row
}

/** The codes of each line of a pasted list or CSV file. A line without any digit is a heading. */
fun pastedLines(text: String): List<List<String>> = text.lines().filter { l -> l.any(Char::isDigit) }
    .map { l -> l.split(',', ';', '\t').map { it.trim().trim('"').trim() }.filter { it.isNotEmpty() } }.filter { it.isNotEmpty() }

/** Tag and serial of a pasted line with both, whichever stands first. */
fun pairOf(first: String, second: String, firstIsTag: Boolean?, secondIsTag: Boolean?) =
    if (firstIsTag == false && secondIsTag != false || secondIsTag == true && firstIsTag != true) NewRow(second, first) else NewRow(first, second)

/** What many assets get: the filled form, to open it again, [summary] to show it and [body] to send it. */
class Template(val fields: Map<String, String>, val picks: Map<String, Option?>, val requestable: Boolean, val byod: Boolean, val summary: List<Pair<String, String>>, val body: JSONObject) {
    fun toJson(): JSONObject = JSONObject().put("fields", JSONObject(fields)).put("requestable", requestable).put("byod", byod).put("body", body)
        .put("picks", JSONObject().apply { picks.forEach { (k, o) -> if (o != null) put(k, JSONArray().put(o.id).put(o.name)) } })
        .put("summary", JSONArray().apply { summary.forEach { put(JSONArray().put(it.first).put(it.second)) } })
}

fun templateOf(j: JSONObject): Template {
    val fields = j.getJSONObject("fields"); val picks = j.getJSONObject("picks"); val summary = j.getJSONArray("summary")
    return Template(fields.keys().asSequence().associateWith { fields.getString(it) }, picks.keys().asSequence().associateWith { k -> picks.getJSONArray(k).let { Option(it.getInt(0), it.getString(1)) } },
        j.getBoolean("requestable"), j.getBoolean("byod"), (0 until summary.length()).map { i -> summary.getJSONArray(i).let { it.getString(0) to it.getString(1) } }, j.getJSONObject("body"))
}

/** The device in a photo, from its codes and what [App.sort] says of them. Null if none of them is clearly a tag or a serial. */
fun photoRow(codes: List<Pair<String, Boolean?>>): NewRow? {
    val all = codes.distinctBy { it.first.uppercase() }
    val tag = all.filter { it.second == true }.map { it.first }
    val serial = all.filter { it.second == false }.map { it.first }
    val rest = all.singleOrNull { it.second == null }?.first.orEmpty()
    val row = NewRow(tag.singleOrNull() ?: if (tag.isEmpty() && serial.size == 1) rest else "", serial.singleOrNull() ?: if (serial.isEmpty() && tag.size == 1) rest else "", closed = true)
    return row.takeIf { it.tag.isNotEmpty() || it.serial.isNotEmpty() }
}

/** Errors that would only repeat for every other asset of the list. */
private val ApiError.stopsAll get() = kind in listOf(ApiError.Kind.NETWORK, ApiError.Kind.SIGNED_OUT, ApiError.Kind.FORBIDDEN, ApiError.Kind.BUSY, ApiError.Kind.NOT_SNIPE)

@Composable
fun PasteButton(modifier: Modifier = Modifier, enabled: Boolean = true, help: Int, onList: (List<List<String>>) -> Unit) {
    var open by remember { mutableStateOf(false) }
    var text by remember { mutableStateOf("") }
    OutlinedButton({ open = true }, modifier.fillMaxWidth().heightIn(min = 52.dp), enabled, Rounded, ButtonDefaults.outlinedButtonColors(MaterialTheme.colorScheme.surfaceContainer), contentPadding = PaddingValues(8.dp)) { Icon(Icons.Default.ContentPaste, null); Spacer(Modifier.width(8.dp)); Text(t(R.string.paste_list)) }
    if (open) AlertDialog({ open = false }, title = { Text(t(R.string.paste_list)) }, text = {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(t(help), style = MaterialTheme.typography.bodySmall)
            OutlinedTextField(text, { text = it }, Modifier.fillMaxWidth(), minLines = 6, maxLines = 10, shape = Rounded)
        }
    }, confirmButton = { TextButton({ onList(pastedLines(text)); text = ""; open = false }, enabled = pastedLines(text).isNotEmpty()) { Text("${t(R.string.add_lines)} (${pastedLines(text).size})") } },
        dismissButton = { TextButton({ open = false }) { Text(t(R.string.close)) } })
}

/** What all of them get. Pressing it opens the form. */
@Composable
private fun TemplateCard(title: Int, template: Template?, enabled: Boolean, onOpen: () -> Unit) = Panel(Modifier.fillMaxWidth(), { if (enabled) onOpen() }) {
    Row(Modifier.padding(16.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
        Column(Modifier.weight(1f), Arrangement.spacedBy(4.dp)) {
            Text(t(title), style = MaterialTheme.typography.titleMedium)
            if (template == null) Text(t(R.string.choose_details), color = MaterialTheme.colorScheme.onSurfaceVariant)
            else template.summary.forEach { (label, value) -> Text("$label: $value", style = MaterialTheme.typography.bodyMedium) }
        }
        Icon(Icons.Default.Edit, t(R.string.edit), tint = MaterialTheme.colorScheme.primary)
    }
}

@Composable
private fun Line(title: String, below: String, problem: String?, enabled: Boolean, onPress: (() -> Unit)?, onRemove: () -> Unit) = Panel(Modifier.fillMaxWidth(), onPress?.takeIf { enabled }) {
    Row(Modifier.padding(start = 16.dp, top = 6.dp, bottom = 6.dp), verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f)) {
            Text(title, style = MaterialTheme.typography.titleSmall)
            if (below.isNotEmpty()) Text(below, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
            problem?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.error) }
        }
        IconButton(onRemove, enabled = enabled) { Icon(Icons.Default.Close, t(R.string.clear)) }
    }
}

@Composable
private fun ManyPage(title: Int, busy: Boolean, count: Int, ready: Boolean, onSave: () -> Unit, content: LazyListScope.() -> Unit) =
    Page(t(title), bottom = { BigButton("${t(R.string.save)}: ${t(R.string.count, count)}", ready && count > 0, busy, onSave) }) {
        if (busy) LinearProgressIndicator(Modifier.fillMaxWidth())
        LazyColumn(Modifier.fillMaxSize().arrive(), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp), content = content)
    }

/** New assets that share a model and other details; only tag and serial differ. */
@Composable
fun AddManyScreen(screen: Screen.AddMany) {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    val rows = screen.rows
    var busy by remember { mutableStateOf(false) }
    var typed by remember { mutableStateOf("") }
    var editing by remember { mutableStateOf<NewRow?>(null) }
    var clearing by remember { mutableStateOf(false) }
    val twice = t(R.string.already_scanned); val useless = t(R.string.no_tag_or_serial); val exists = t(R.string.serial_exists); val result = t(R.string.many_result)
    val finish = t(R.string.finish_first)

    LaunchedEffect(Unit) { app.learn() }
    // An hour of scanning must not be lost by a call or an empty battery.
    LaunchedEffect(Unit) { snapshotFlow { rows.toList() to screen.template }.collect { (r, t) -> app.keepDraft(r, t) } }

    fun add(code: String): Boolean {
        val (text, isTag) = app.sort(code) ?: run { app.errorTone(); app.message = useless; return false }
        val next = placeCode(rows, text, isTag) ?: run { app.errorTone(); app.message = "$twice: $text"; return false }
        rows.clear(); rows.addAll(next)
        return true
    }
    OnScan { if (busy) { app.errorTone(); app.message = finish } else add(it) }

    fun save() = scope.launch {
        busy = true
        var saved = 0
        try {
            for (row in rows.toList()) {
                try {
                    // The server may allow the same serial twice; a second asset for one device is never meant here.
                    val known = if (row.serial.isEmpty()) emptyList() else patiently { app.api!!.bySerial(row.serial) }
                    if (known.isNotEmpty()) { screen.problems[row] = exists.format(known[0].tag); continue }
                    val body = JSONObject(screen.template!!.body.toString()).put("asset_tag", row.tag).put("serial", row.serial.ifEmpty { JSONObject.NULL })
                    patiently { app.api!!.send("POST", "hardware", body) }
                    rows.remove(row); screen.problems.remove(row); saved++
                } catch (e: ApiError) {
                    screen.problems[row] = app.text(e)
                    if (e.stopsAll) break
                }
            }
        } finally { busy = false; if (saved > 0) app.changes++ }
        if (rows.isNotEmpty()) app.errorTone()
        app.message = result.format(saved, rows.size)
    }

    editing?.let { old ->
        var tag by remember(old) { mutableStateOf(old.tag) }
        var serial by remember(old) { mutableStateOf(old.serial) }
        AlertDialog({ editing = null }, title = { Text(t(R.string.edit)) }, text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Field(t(R.string.tag), tag, { tag = it })
                Field(t(R.string.serial), serial, { serial = it })
                TextButton({ tag = serial.also { serial = tag } }) { Icon(Icons.Default.SwapVert, null); Spacer(Modifier.width(8.dp)); Text(t(R.string.swap)) }
            }
        }, confirmButton = { TextButton({
            val i = rows.indexOf(old)
            if (i >= 0) { rows[i] = NewRow(latinDigits(tag.trim()), latinDigits(serial.trim()), old.closed); screen.problems.remove(old) }
            editing = null
        }) { Text(t(R.string.save)) } }, dismissButton = { TextButton({ editing = null }) { Text(t(R.string.close)) } })
    }
    if (clearing) AlertDialog({ clearing = false }, title = { Text(t(R.string.clear_list)) }, text = { Text(t(R.string.count, rows.size)) },
        confirmButton = { TextButton({ rows.clear(); screen.problems.clear(); clearing = false }) { Text(t(R.string.clear_list)) } }, dismissButton = { TextButton({ clearing = false }) { Text(t(R.string.close)) } })

    val open = rows.lastOrNull()?.takeIf { it.isOpen }
    ManyPage(R.string.add_many, busy, rows.size, screen.template != null && rows.all { it.tag.isNotEmpty() }, { save() }) {
        item {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                TemplateCard(R.string.same_for_all, screen.template, !busy) { app.open(Screen.Edit(shared = Shared(true, screen.template, null) { screen.template = it })) }
                ScanPrompt(when { open == null -> t(R.string.scan_each); open.serial.isEmpty() -> t(R.string.now_serial, open.tag); else -> t(R.string.now_tag, open.serial) })
                if (open != null && open.tag.isNotEmpty()) TextButton({ rows[rows.lastIndex] = open.copy(closed = true) }, Modifier.fillMaxWidth()) { Text(t(R.string.no_serial_next)) }
                SearchField(t(R.string.tag_or_serial), typed, { typed = it }, icon = Icons.Default.Check, onDone = { if (!busy && typed.isNotBlank() && add(typed)) typed = "" })
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                PasteButton(Modifier.weight(1f), !busy, help = R.string.paste_new_help) { lines ->
                    var skipped = 0
                    lines.forEach { l ->
                        if (l.size < 2) { if (!add(l[0])) skipped++ } else {
                            val (a, b) = l.take(2).map { app.sort(it) ?: (latinDigits(it) to null) }
                            val row = pairOf(a.first, b.first, a.second, b.second)
                            if (rows.any { it.tag.equals(row.tag, true) || it.serial.equals(row.serial, true) }) skipped++ else rows.add(row)
                        }
                    }
                    if (skipped > 0) app.message = "$twice: $skipped"
                }
                PhotoButton(true, Modifier.weight(1f), busy) { app.open(Screen.Photos(it, into = screen)) }
                }
                if (rows.isNotEmpty()) Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(t(R.string.count, rows.size), Modifier.weight(1f), style = MaterialTheme.typography.titleSmall)
                    TextButton({ clearing = true }, enabled = !busy) { Text(t(R.string.clear_list)) }
                }
            }
        }
        items(rows.asReversed()) { row ->
            val missing = if (row.tag.isEmpty()) t(R.string.no_tag) else null
            Line(row.tag.ifEmpty { "—" }, if (row.serial.isEmpty()) t(R.string.no_serial) else "${t(R.string.serial)}: ${row.serial}", screen.problems[row] ?: missing, !busy, { editing = row }) { rows.remove(row); screen.problems.remove(row) }
        }
    }
}

/** The same change on many assets. */
@Composable
fun EditManyScreen(screen: Screen.EditMany) {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    val assets = screen.assets
    val problems = remember { mutableStateMapOf<Int, String>() }
    var busy by remember { mutableStateOf(false) }
    var typed by remember { mutableStateOf("") }
    val result = t(R.string.many_result); val finish = t(R.string.finish_first)
    val finder = rememberFinder(assets)
    OnScan { if (busy) { app.errorTone(); app.message = finish } else finder(listOf(it)) }

    fun save() = scope.launch {
        busy = true
        var saved = 0
        try {
            for (a in assets.toList()) try {
                patiently { app.api!!.send("PATCH", "hardware/${a.id}", JSONObject(screen.template!!.body.toString())) }
                assets.removeAll { it.id == a.id }; problems.remove(a.id); saved++
            } catch (e: ApiError) {
                problems[a.id] = app.text(e)
                if (e.stopsAll) break
            }
        } finally { busy = false; if (saved > 0) app.changes++ }
        if (assets.isEmpty()) app.back() else app.errorTone()
        app.message = result.format(saved, assets.size)
    }

    ManyPage(R.string.edit_many, busy, assets.size, screen.template != null, { save() }) {
        item {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                // Custom fields belong to a model, so they are offered only if all have the same one.
                TemplateCard(R.string.change_for_all, screen.template, !busy) { app.open(Screen.Edit(shared = Shared(false, screen.template, assets.map { it.model }.distinctBy { it?.id }.singleOrNull()) { screen.template = it })) }
                ScanPrompt(t(R.string.scan_to_list))
                SearchField(t(R.string.tag_or_serial), typed, { typed = it }, icon = Icons.Default.Check, onDone = { if (!busy && typed.isNotBlank()) { finder(listOf(typed)); typed = "" } })
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                PasteButton(Modifier.weight(1f), !busy, help = R.string.paste_help) { lines -> finder(lines.map { it[0] }) }
                PhotoButton(true, Modifier.weight(1f), busy) { app.open(Screen.Photos(it, into = screen)) }
                }
            }
        }
        items(assets) { a -> Line(a.tag, listOf(a.title, a.holder?.name.orEmpty()).filter { it.isNotEmpty() }.joinToString(" · "), problems[a.id], !busy, null) { assets.remove(a); problems.remove(a.id) } }
    }
}

/** Looks codes up and adds the assets to [list]. The codes that no single asset has are shown together. */
@Composable
fun rememberFinder(list: MutableList<Asset>, onFound: () -> Unit = {}): (List<String>) -> Unit {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    var failed by remember { mutableStateOf<List<String>>(emptyList()) }
    var searching by remember { mutableIntStateOf(0) }
    if (searching > 0) AlertDialog({}, title = { Text(t(R.string.looking_up, searching)) }, text = { LinearProgressIndicator(Modifier.fillMaxWidth()) }, confirmButton = {})
    if (failed.isNotEmpty()) AlertDialog({ failed = emptyList() }, title = { Text(t(R.string.not_found_title)) }, text = { LazyColumn { items(failed) { Text(it, Modifier.padding(vertical = 4.dp)) } } },
        confirmButton = { TextButton({ failed = emptyList() }) { Text(t(R.string.close)) } })
    val twice = t(R.string.already_scanned); val several = t(R.string.several)
    return { codes ->
        scope.launch {
            val bad = mutableListOf<String>()
            try {
                codes.forEachIndexed { i, code ->
                    if (codes.size > 1) searching = codes.size - i
                    try {
                        val found = patiently { app.api!!.find(code) }
                        val a = found.singleOrNull()
                        if (a == null) bad += if (found.isEmpty()) code else "$code: $several"
                        else if (list.any { it.id == a.id }) { if (codes.size == 1) app.message = "$twice: ${a.tag}" }
                        else { list.add(0, a); onFound() }
                    } catch (e: ApiError) { bad += "$code: ${app.text(e)}"; if (e.stopsAll) { bad += codes.drop(i + 1); return@launch } }
                }
            } finally { searching = 0; if (bad.isNotEmpty()) { app.errorTone(); failed = bad } }
        }
    }
}

/** What to do with the assets ticked in a list. */
@Composable
fun ChosenBar(assets: List<Asset>, onClear: () -> Unit) {
    val app = LocalApp.current
    Surface(color = MaterialTheme.colorScheme.surfaceContainerHigh) {
        Column(Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 8.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(t(R.string.chosen, assets.size), Modifier.weight(1f), style = MaterialTheme.typography.titleSmall)
                TextButton(onClear) { Text(t(R.string.clear)) }
            }
            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                @Composable fun Act(text: Int, screen: () -> Screen) = FilledTonalButton({ app.open(screen()) }, Modifier.weight(1f).heightIn(min = 52.dp), assets.isNotEmpty(), Rounded, contentPadding = PaddingValues(4.dp)) { Text(t(text), textAlign = TextAlign.Center, maxLines = 2) }
                Mode.entries.forEach { m -> Act(m.title) { Screen.Batch(m, ready = assets.toList()) } }
                Act(R.string.edit) { Screen.EditMany(assets.toList()) }
            }
        }
    }
}
