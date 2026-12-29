package io.github.snipescan

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

@Composable
fun t(id: Int, vararg args: Any) = stringResource(id, *args)

/** Gives scans to this screen while it is shown. */
@Composable
fun OnScan(handler: (String) -> Unit) {
    val app = LocalApp.current
    val current by rememberUpdatedState(handler)
    DisposableEffect(Unit) {
        val mine: (String) -> Unit = { current(it) }
        app.scanHandlers.add(mine)
        onDispose { app.scanHandlers.remove(mine) }
    }
}

/** The usual answer to a scan: open the asset, or say what is wrong. Returns the function that does it. */
@Composable
fun rememberOpenByCode(): (String) -> Unit {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    var unknown by remember { mutableStateOf<Pair<String, Boolean?>?>(null) }
    var several by remember { mutableStateOf<List<Asset>>(emptyList()) }
    unknown?.let { (code, isTag) ->
        // The likely one stands out; the other stays one tap away, because the guess can be wrong.
        val asTag: @Composable () -> Unit = { Text(t(R.string.add_as_tag)) }
        val asSerial: @Composable () -> Unit = { Text(t(R.string.add_as_serial)) }
        val add = { tag: Boolean -> unknown = null; app.open(if (tag) Screen.Edit(tag = code) else Screen.Edit(serial = code)) }
        val looks = when (isTag) { true -> t(R.string.looks_tag); false -> t(R.string.looks_serial); null -> t(R.string.looks_unclear) }
        AlertDialog({ unknown = null }, title = { Text(t(R.string.not_found_title)) }, text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(t(R.string.not_found, code))
                Text(looks, style = MaterialTheme.typography.titleSmall)
                Button({ add(isTag != false) }, Modifier.fillMaxWidth(), content = { if (isTag != false) asTag() else asSerial() })
                OutlinedButton({ add(isTag == false) }, Modifier.fillMaxWidth(), content = { if (isTag == false) asTag() else asSerial() })
            }
        }, confirmButton = { TextButton({ unknown = null }) { Text(t(R.string.close)) } })
    }
    if (several.isNotEmpty()) AlertDialog({ several = emptyList() }, title = { Text(t(R.string.several)) },
        text = { LazyColumn { items(several) { a -> AssetRow(a) { several = emptyList(); app.open(Screen.Detail(a.id)) } } } },
        confirmButton = { TextButton({ several = emptyList() }) { Text(t(R.string.close)) } })
    return { code ->
        scope.launch {
            app.attempt {
                (readCode(code, app.api!!.server) as? Code.Item)?.let { app.open(Screen.StockItem(it.kind, it.id)); return@attempt }
                val found = app.api!!.find(code)
                when (found.size) {
                    0 -> { app.errorTone(); app.learn(); unknown = app.sort(code) ?: (latinDigits(code.trim()) to null) }
                    1 -> if ((app.stack.last().second as? Screen.Detail) != null) app.replace(Screen.Detail(found[0].id)) else app.open(Screen.Detail(found[0].id))
                    else -> several = found
                }
            }
        }
    }
}

/** Runs [block]; a failure becomes the message at the bottom of the screen. */
suspend fun App.attempt(block: suspend () -> Unit): Boolean = try {
    block(); true
} catch (e: CancellationException) {
    throw e
} catch (e: Exception) {
    errorTone(); message = text(e); false
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun Page(title: String, actions: @Composable RowScope.() -> Unit = {}, bottom: @Composable () -> Unit = {}, content: @Composable ColumnScope.() -> Unit) {
    val app = LocalApp.current
    val bar = remember { SnackbarHostState() }
    app.message?.let { m -> LaunchedEffect(m) { try { bar.showSnackbar(m, duration = if (m.length > 60) SnackbarDuration.Long else SnackbarDuration.Short) } finally { if (app.message == m) app.message = null } } }
    Scaffold(
        topBar = {
            TopAppBar({ Text(title, maxLines = 1, overflow = TextOverflow.Ellipsis) }, actions = actions, navigationIcon = {
                if (app.stack.size > 1) IconButton(app::back) { Icon(Icons.AutoMirrored.Filled.ArrowBack, t(R.string.back)) }
            }, colors = LocalHeader.current.let { h -> TopAppBarDefaults.topAppBarColors(h.top, h.top, h.text, h.text, h.text) })
        },
        bottomBar = { Box(Modifier.navigationBarsPadding().imePadding()) { bottom() } },
        snackbarHost = { SnackbarHost(bar) },
    ) { pad -> Column(Modifier.padding(pad).consumeWindowInsets(pad).fillMaxSize(), content = content) }
}

class Loaded<T>(val value: T?, val error: String?, val retry: () -> Unit)

/** Loads when shown, when [keys] change and after every change made in the app. */
@Composable
fun <T> load(vararg keys: Any?, block: suspend (Api) -> T): Loaded<T> {
    val app = LocalApp.current
    var round by remember { mutableIntStateOf(0) }
    var value by remember(*keys) { mutableStateOf<T?>(null) }
    var error by remember(*keys) { mutableStateOf<String?>(null) }
    LaunchedEffect(*keys, round, app.changes) {
        val api = app.api ?: return@LaunchedEffect
        error = null
        try { value = block(api) } catch (e: CancellationException) { throw e } catch (e: Exception) { error = app.text(e) }
    }
    return Loaded(value, error) { round++ }
}

@Composable
fun <T> Show(loaded: Loaded<T>, content: @Composable (T) -> Unit) {
    val value = loaded.value
    when {
        value != null -> content(value)
        loaded.error != null -> Column(Modifier.fillMaxSize().padding(24.dp), Arrangement.Center, Alignment.CenterHorizontally) {
            Text(loaded.error, textAlign = TextAlign.Center)
            Spacer(Modifier.height(12.dp))
            Button(loaded.retry) { Text(t(R.string.retry)) }
        }
        else -> Box(Modifier.fillMaxSize(), Alignment.Center) { CircularProgressIndicator() }
    }
}

private val Asset.color get() = when {
    holder != null || statusMeta == "deployed" -> Color(0xFF155A94)
    statusMeta == "deployable" -> Color(0xFF1F6B2A)
    statusMeta == "archived" || statusMeta == "undeployable" -> Color(0xFFB3261E)
    else -> Color(0xFF7A4F00)
}

@Composable
fun StatusChip(asset: Asset) = Surface(color = asset.color.soft(), contentColor = asset.color.readable(), shape = CircleShape) {
    Row(Modifier.padding(horizontal = 10.dp, vertical = 3.dp), Arrangement.spacedBy(6.dp), Alignment.CenterVertically) {
        Box(Modifier.size(7.dp).background(LocalContentColor.current, CircleShape))
        Text(asset.status?.name.orEmpty(), style = MaterialTheme.typography.labelMedium, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
fun AssetRow(asset: Asset, onClick: () -> Unit) = Panel(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp), onClick) {
    Row(Modifier.padding(12.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
        IconBadge(Icons.Default.Devices, asset.color)
        Column(Modifier.weight(1f)) {
            Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(8.dp), Alignment.CenterVertically) {
                Text(asset.tag, Modifier.weight(1f), style = MaterialTheme.typography.titleMedium)
                Box(Modifier.weight(1.3f), Alignment.CenterEnd) { StatusChip(asset) }
            }
            Text(asset.title, style = MaterialTheme.typography.bodyMedium)
            val where = asset.holder?.name ?: asset.location
            if (where.isNotEmpty()) Text(where, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

/** The white field on top of a list. With [onDone] it has its own button. */
@Composable
fun SearchField(label: String, value: String, onChange: (String) -> Unit, modifier: Modifier = Modifier, icon: ImageVector = Icons.Default.Search, onDone: (() -> Unit)? = null) {
    val box = MaterialTheme.colorScheme.surfaceContainer
    TextField(value, onChange, modifier.fillMaxWidth(), label = { Text(label) }, singleLine = true, shape = Rounded,
        leadingIcon = if (onDone == null) ({ Icon(icon, null) }) else null,
        trailingIcon = {
            if (onDone != null) FilledIconButton(onDone, Modifier.padding(end = 6.dp).size(44.dp), enabled = value.isNotBlank(), shape = RoundedCornerShape(12.dp)) { Icon(icon, t(R.string.search)) }
            else if (value.isNotEmpty()) IconButton({ onChange("") }) { Icon(Icons.Default.Clear, t(R.string.clear)) }
        },
        colors = TextFieldDefaults.colors(focusedContainerColor = box, unfocusedContainerColor = box, focusedIndicatorColor = Color.Transparent, unfocusedIndicatorColor = Color.Transparent),
        keyboardOptions = KeyboardOptions(autoCorrectEnabled = false, imeAction = if (onDone == null) ImeAction.Search else ImeAction.Done),
        keyboardActions = KeyboardActions(onDone = onDone?.let { { it() } }))
}

@Composable
private fun fieldColors() = MaterialTheme.colorScheme.surfaceContainer.let { OutlinedTextFieldDefaults.colors(focusedContainerColor = it, unfocusedContainerColor = it, errorContainerColor = it, unfocusedBorderColor = MaterialTheme.colorScheme.outline.copy(alpha = .5f)) }

@Composable
fun Field(label: String, value: String, onChange: (String) -> Unit, modifier: Modifier = Modifier, lines: Int = 1, number: Boolean = false, onDone: (() -> Unit)? = null) =
    OutlinedTextField(value, onChange, modifier.fillMaxWidth(), label = { Text(label) }, singleLine = lines == 1, minLines = lines, shape = Rounded, colors = fieldColors(),
        keyboardOptions = if (number) KeyboardOptions(keyboardType = KeyboardType.Number) else if (onDone == null) KeyboardOptions.Default else KeyboardOptions(autoCorrectEnabled = false, imeAction = ImeAction.Done),
        keyboardActions = KeyboardActions(onDone = onDone?.let { { it() } }))

/** A typed date in either calendar. Under it stands the date that will be saved. */
@Composable
fun DateField(label: String, value: String, saved: String = "", onChange: (String) -> Unit) {
    val iso = isoDate(value)
    val changed = value != saved && value.isNotBlank()
    OutlinedTextField(value, onChange, Modifier.fillMaxWidth(), label = { Text(label) }, singleLine = true, shape = Rounded, colors = fieldColors(), isError = changed && iso == null,
        placeholder = { Text("1405/10/08 · 2026-12-29") }, supportingText = { if (changed) Text(iso ?: t(R.string.bad_date)) })
}

/** Label and text, one under the other; empty ones are left out. */
@Composable
fun Lines(lines: List<Pair<String, String>>) {
    val filled = lines.filter { it.second.isNotEmpty() }
    if (filled.isNotEmpty()) Panel {
        Column(Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
            filled.forEachIndexed { i, (label, value) ->
                if (i > 0) HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant)
                Row(Modifier.padding(vertical = 10.dp)) {
                    Text(label, Modifier.weight(.4f), color = MaterialTheme.colorScheme.onSurfaceVariant, style = MaterialTheme.typography.bodyMedium)
                    Text(value, Modifier.weight(.6f), style = MaterialTheme.typography.bodyMedium)
                }
            }
        }
    }
}

/** Person, location or asset, as "user", "location" or "asset" with the chosen one. */
@Composable
fun TargetPicker(target: Pair<String, Option>?, onChoose: (Pair<String, Option>?) -> Unit) {
    val kinds = listOf(Triple("user", R.string.person, "users"), Triple("location", R.string.location, "locations"), Triple("asset", R.string.asset, "hardware"))
    var chosen by rememberSaveable { mutableIntStateOf(0) }
    // A scanned asset switches the choice by itself.
    val kind = target?.let { t -> kinds.indexOfFirst { it.first == t.first } } ?: chosen
    SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) {
        kinds.forEachIndexed { i, k -> SegmentedButton(kind == i, { if (kind != i) onChoose(null); chosen = i }, SegmentedButtonDefaults.itemShape(i, kinds.size)) { Text(t(k.second)) } }
    }
    Picker(t(kinds[kind].second), kinds[kind].third, target?.second) { o -> chosen = kind; onChoose(o?.let { kinds[kind].first to it }) }
}

@Composable
fun BigButton(text: String, enabled: Boolean = true, busy: Boolean = false, onClick: () -> Unit) =
    Button(onClick, Modifier.fillMaxWidth().padding(16.dp).heightIn(min = 56.dp), enabled = enabled && !busy, shape = Rounded) {
        if (busy) CircularProgressIndicator(Modifier.size(24.dp), strokeWidth = 2.dp) else Text(text, style = MaterialTheme.typography.titleMedium)
    }

/** A line that opens a searchable list from one of Snipe-IT's select lists. */
@Composable
fun Picker(label: String, list: String, chosen: Option?, onChoose: (Option?) -> Unit) {
    var open by remember { mutableStateOf(false) }
    Surface(onClick = { open = true }, shape = Rounded, color = MaterialTheme.colorScheme.surfaceContainer, border = BorderStroke(1.dp, MaterialTheme.colorScheme.outline.copy(alpha = .5f)), modifier = Modifier.fillMaxWidth()) {
        Row(Modifier.padding(start = 16.dp, top = 8.dp, bottom = 8.dp, end = 4.dp).heightIn(min = 44.dp), verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text(label, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(chosen?.name ?: t(R.string.choose), style = MaterialTheme.typography.bodyLarge)
            }
            if (chosen != null) IconButton({ onChoose(null) }) { Icon(Icons.Default.Clear, t(R.string.clear)) }
            else Icon(Icons.Default.ArrowDropDown, null, Modifier.padding(12.dp))
        }
    }
    if (open) Dialog({ open = false }, DialogProperties(usePlatformDefaultWidth = false)) {
        Surface(Modifier.fillMaxSize()) {
            Column(Modifier.systemBarsPadding().imePadding()) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    IconButton({ open = false }) { Icon(Icons.Default.Close, t(R.string.close)) }
                    Text(label, style = MaterialTheme.typography.titleLarge)
                }
                OptionList(list) { onChoose(it); open = false }
            }
        }
    }
}

@Composable
fun OptionList(list: String, onChoose: (Option) -> Unit) {
    var search by remember { mutableStateOf("") }
    SearchField(t(R.string.search), search, { search = it }, Modifier.padding(horizontal = 16.dp, vertical = 12.dp))
    val found = load(list, search) { api ->
        delay(if (search.isEmpty()) 0 else 300)
        api.get("$list/selectlist?search=${enc(latinDigits(search))}").optJSONArray("results").objects().map { Option(it.getInt("id"), it.str("text")) }
    }
    Show(found) { options ->
        if (options.isEmpty()) Empty(t(R.string.nothing))
        LazyColumn(Modifier.arrive()) { items(options) { o ->
            Row(Modifier.fillMaxWidth().clickable { onChoose(o) }.padding(horizontal = 16.dp, vertical = if (list == "users") 8.dp else 16.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
                if (list == "users") Initial(o.name)
                Text(o.name, style = MaterialTheme.typography.bodyLarge)
            }
            HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant)
        } }
    }
}

private val personColors = listOf(0xFF155A94, 0xFF0B6B5E, 0xFF7A4F00, 0xFF7B3F80, 0xFF9C3F2B, 0xFF414F9C).map { Color(it) }

/** The first letter of a name on a colour that stays the same for that person. */
@Composable
fun Initial(name: String) = personColors[name.hashCode().mod(personColors.size)].let { c ->
    Box(Modifier.size(40.dp).background(c.soft(), CircleShape), Alignment.Center) { Text(name.trim().take(1).uppercase(), color = c.readable(), style = MaterialTheme.typography.titleMedium) }
}

@Composable
fun Empty(text: String) = Text(text, Modifier.fillMaxWidth().padding(32.dp), textAlign = TextAlign.Center, color = MaterialTheme.colorScheme.onSurfaceVariant)

/** Says how to scan here: with the scan key, if there is one, or the camera. */
@Composable
fun ScanPrompt(text: String) {
    val app = LocalApp.current
    Surface(color = LocalHeader.current.card, contentColor = LocalHeader.current.text, shape = RoundedCornerShape(20.dp), modifier = Modifier.fillMaxWidth()) {
        Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(16.dp)) {
            ScanFrame(48.dp)
            Column(Modifier.weight(1f)) {
                Text(text, style = MaterialTheme.typography.titleMedium)
                if (app.hasScanner && !app.isPhone) Text(t(R.string.press_key), style = MaterialTheme.typography.bodyMedium)
            }
            Button(app::openCamera, colors = ButtonDefaults.buttonColors(Color.White, LocalHeader.current.button), shape = Rounded, contentPadding = PaddingValues(horizontal = 14.dp, vertical = 12.dp)) {
                Icon(Icons.Default.PhotoCamera, null, Modifier.size(20.dp)); Spacer(Modifier.width(6.dp)); Text(t(R.string.camera))
            }
        }
    }
}
