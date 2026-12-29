package io.github.snipescan

import android.graphics.ImageDecoder
import android.net.Uri
import android.os.Build
import android.util.Base64
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.Image
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.foundation.clickable
import androidx.compose.foundation.selection.toggleable
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.semantics.Role
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.io.ByteArrayOutputStream
import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.ui.graphics.Color
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.focus.onFocusChanged
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.launch
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import org.json.JSONObject

@Composable
fun LoginScreen() {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    var server by rememberSaveable { mutableStateOf(app.lastServer) }
    var withToken by rememberSaveable { mutableStateOf(false) }
    var username by rememberSaveable { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var token by remember { mutableStateOf("") }
    var login by remember { mutableStateOf<WebLogin?>(null) }
    var code by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val device = Build.MODEL
    val badAddress = t(R.string.bad_address)
    val badToken = t(R.string.bad_token)

    OnScan { if (it.startsWith("http", true)) server = it else if (withToken) token = it }

    fun signIn() = scope.launch {
        busy = true; error = null
        try {
            var address = server.trim().trimEnd('/').removeSuffix("/login")
            if ("://" !in address) address = "https://$address"
            if (runCatching { java.net.URI(address).host }.getOrNull() == null) { error = badAddress; return@launch }
            val api = when {
                withToken -> Api(address, token.filterNot { it.isWhitespace() })
                login != null -> login!!.let { Api(it.server, it.code(code, device)) }
                else -> WebLogin(address).let { w -> login = w; val made = w.start(username.trim(), password, device); Api(w.server, made) }
            }
            val me = api.get("users/me")
            app.signIn(api, me.str("name"), me.str("locale"))
        } catch (e: ApiError) {
            if (e.kind != ApiError.Kind.NEEDS_CODE && e.kind != ApiError.Kind.WRONG_CODE) login = null
            error = if (withToken && e.kind == ApiError.Kind.SIGNED_OUT) badToken else app.text(e).ifEmpty { null }
        } finally { busy = false }
    }

    Column(Modifier.fillMaxSize().background(LocalHeader.current.top).statusBarsPadding().background(MaterialTheme.colorScheme.background).navigationBarsPadding().imePadding().verticalScroll(rememberScrollState())) {
      Hero(plain = true) {
        Row(Modifier.padding(horizontal = 8.dp, vertical = 20.dp), Arrangement.spacedBy(20.dp), Alignment.CenterVertically) {
            ScanFrame(64.dp)
            Text(t(R.string.app_name), style = MaterialTheme.typography.headlineSmall)
        }
      }
      Column(Modifier.padding(24.dp), Arrangement.spacedBy(12.dp)) {
        if (login != null && !busy || code.isNotEmpty()) {
            Text(t(R.string.code_help))
            OutlinedTextField(code, { code = it }, Modifier.fillMaxWidth(), label = { Text(t(R.string.code)) }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number))
            TextButton({ login = null; code = ""; error = null }) { Text(t(R.string.back)) }
        } else {
            SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) {
                SegmentedButton(!withToken, { withToken = false; error = null }, SegmentedButtonDefaults.itemShape(0, 2)) { Text(t(R.string.password)) }
                SegmentedButton(withToken, { withToken = true; error = null }, SegmentedButtonDefaults.itemShape(1, 2)) { Text(t(R.string.token)) }
            }
            OutlinedTextField(server, { server = it }, Modifier.fillMaxWidth(), label = { Text(t(R.string.server)) }, placeholder = { Text("https://assets.example.com") }, singleLine = true, keyboardOptions = KeyboardOptions(autoCorrectEnabled = false, keyboardType = KeyboardType.Uri))
            if (server.trim().startsWith("http://", true)) Text(t(R.string.not_encrypted), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            if (withToken) {
                OutlinedTextField(token, { token = it }, Modifier.fillMaxWidth(), label = { Text(t(R.string.token)) }, maxLines = 4, visualTransformation = PasswordVisualTransformation(), keyboardOptions = KeyboardOptions(autoCorrectEnabled = false, keyboardType = KeyboardType.Password))
                Text(t(R.string.token_help), style = MaterialTheme.typography.bodySmall)
            } else {
                OutlinedTextField(username, { username = it }, Modifier.fillMaxWidth(), label = { Text(t(R.string.username)) }, singleLine = true, keyboardOptions = KeyboardOptions(autoCorrectEnabled = false, keyboardType = KeyboardType.Email))
                OutlinedTextField(password, { password = it }, Modifier.fillMaxWidth(), label = { Text(t(R.string.password_field)) }, singleLine = true, visualTransformation = PasswordVisualTransformation(), keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password))
                Text(t(R.string.password_help), style = MaterialTheme.typography.bodySmall)
            }
        }
        error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
        val ready = server.isNotBlank() && if (withToken) token.isNotBlank() else username.isNotBlank() && password.isNotEmpty()
        Button({ signIn() }, Modifier.fillMaxWidth().heightIn(min = 56.dp), enabled = ready && !busy, shape = Rounded) {
            if (busy) CircularProgressIndicator(Modifier.size(24.dp), strokeWidth = 2.dp) else Text(t(R.string.sign_in), style = MaterialTheme.typography.titleMedium)
        }
      }
    }
}

@Composable
fun HomeScreen() {
    val app = LocalApp.current
    val openCode = rememberOpenByCode()
    var typed by rememberSaveable { mutableStateOf("") }
    OnScan(openCode)
    LaunchedEffect(Unit) { app.learnSite(); app.learn() }
    val due = load { it.get("hardware/audit/due-or-overdue?limit=1").optInt("total") }
    val dark = LocalDark.current
    Page(app.siteName.ifEmpty { t(R.string.app_name) }, actions = {
        IconButton({ app.chooseLook(if (dark) "light" else "dark") }) { Icon(if (dark) Icons.Default.LightMode else Icons.Default.DarkMode, t(if (dark) R.string.look_light else R.string.look_dark)) }
        IconButton({ app.open(Screen.Settings) }) { Icon(Icons.Default.Settings, t(R.string.settings)) } }) {
        Column(Modifier.fillMaxSize()) {
            Hero {
                ScanPrompt(t(R.string.scan_asset))
                val go = { if (typed.isNotBlank()) { openCode(typed); typed = "" } }
                SearchField(t(R.string.tag_or_serial), typed, { typed = it }, onDone = go)
            }
            Column(Modifier.weight(1f).verticalScroll(rememberScrollState()).arrive().padding(horizontal = 16.dp, vertical = 12.dp), Arrangement.spacedBy(10.dp)) {
                due.value?.takeIf { it > 0 }?.let { n ->
                    Panel(Modifier.fillMaxWidth(), { app.open(Screen.Assets("due")) }) {
                        Row(Modifier.padding(12.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
                            IconBadge(Icons.Default.EventBusy, Color(0xFF7A4F00)); Text(t(R.string.due_count, n), style = MaterialTheme.typography.titleSmall)
                        }
                    }
                }
                PhotoButton(true) { app.open(Screen.Photos(it)) }
                Heading(t(R.string.many))
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    Tile(Icons.Default.PersonAdd, t(R.string.checkout), Color(0xFF155A94)) { app.open(Screen.Batch(Mode.CHECKOUT)) }
                    Tile(Icons.Default.AssignmentReturn, t(R.string.checkin), Color(0xFF0B6B5E)) { app.open(Screen.Batch(Mode.CHECKIN)) }
                    Tile(Icons.Default.FactCheck, t(R.string.audit), Color(0xFF7A4F00)) { app.open(Screen.Batch(Mode.AUDIT)) }
                }
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    Tile(Icons.Default.LibraryAdd, t(R.string.add_many), Color(0xFF1F6B2A)) { app.open(app.addMany()) }
                    Tile(Icons.Default.EditNote, t(R.string.edit_many), Color(0xFF7B3F80)) { app.open(Screen.EditMany()) }
                    Spacer(Modifier.weight(1f))
                }
                Heading(t(R.string.browse))
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    Tile(Icons.Default.Devices, t(R.string.assets), Color(0xFF1F5A7A)) { app.open(Screen.Assets()) }
                    Tile(Icons.Default.People, t(R.string.people), Color(0xFF7B3F80)) { app.open(Screen.People) }
                    Tile(Icons.Default.Add, t(R.string.add), Color(0xFF1F6B2A)) { app.open(Screen.Edit()) }
                }
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    Tile(Icons.Default.Headphones, t(R.string.accessories), Color(0xFF9C3F2B)) { app.open(Screen.StockList(Stock.ACCESSORY)) }
                    Tile(Icons.Default.Inventory2, t(R.string.consumables), Color(0xFF6B5B00)) { app.open(Screen.StockList(Stock.CONSUMABLE)) }
                    Tile(Icons.Default.Memory, t(R.string.components), Color(0xFF414F9C)) { app.open(Screen.StockList(Stock.COMPONENT)) }
                }
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    Tile(Icons.Default.Key, t(R.string.licenses), Color(0xFF8A5200)) { app.open(Screen.StockList(Stock.LICENSE)) }
                    Tile(Icons.Default.History, t(R.string.activity), Color(0xFF45565F)) { app.open(Screen.Activity) }
                    Spacer(Modifier.weight(1f))
                }
            }
        }
    }
}

@Composable
private fun RowScope.Tile(icon: ImageVector, text: String, color: Color, onClick: () -> Unit) = Panel(Modifier.weight(1f), onClick) {
    Column(Modifier.padding(vertical = 14.dp, horizontal = 4.dp), Arrangement.spacedBy(8.dp), Alignment.CenterHorizontally) {
        IconBadge(icon, color)
        Text(text, style = MaterialTheme.typography.labelLarge, textAlign = TextAlign.Center)
    }
}

private val filters = listOf(
    Triple("status_id", R.string.status, "statuslabels"), Triple("category_id", R.string.category, "categories/asset"), Triple("model_id", R.string.model, "models"),
    Triple("manufacturer_id", R.string.manufacturer, "manufacturers"), Triple("location_id", R.string.location, "locations"), Triple("company_id", R.string.company, "companies"),
)

@Composable
fun AssetsScreen(screen: Screen.Assets) {
    val app = LocalApp.current
    var show by rememberSaveable { mutableStateOf(screen.filter) }
    var search by rememberSaveable { mutableStateOf("") }
    var choosing by remember { mutableStateOf(false) }
    val chosen = remember { mutableStateMapOf<String, Option>() }
    val openCode = rememberOpenByCode()
    val tick = rememberFinder(screen.chosen)
    OnScan { if (screen.choosing) tick(listOf(it)) else openCode(it) }
    BackHandler(screen.choosing) { screen.choosing = false; screen.chosen.clear() }
    if (choosing) AlertDialog({ choosing = false }, title = { Text(t(R.string.filter)) }, text = {
        Column(Modifier.verticalScroll(rememberScrollState()), Arrangement.spacedBy(8.dp)) {
            filters.forEach { (key, name, list) -> Picker(t(name), list, chosen[key]) { if (it == null) chosen.remove(key) else chosen[key] = it } }
        }
    }, confirmButton = { TextButton({ choosing = false }) { Text(t(R.string.close)) } }, dismissButton = { TextButton({ chosen.clear() }) { Text(t(R.string.clear)) } })
    Page(t(R.string.assets), bottom = { if (screen.choosing) ChosenBar(screen.chosen) { screen.chosen.clear() } }, actions = {
        IconButton({ screen.choosing = !screen.choosing; screen.chosen.clear() }) { Icon(if (screen.choosing) Icons.Default.Close else Icons.Default.Checklist, t(if (screen.choosing) R.string.stop_choosing else R.string.choose_several)) }
        BadgedBox({ if (chosen.isNotEmpty()) Badge { Text(chosen.size.toString()) } }, Modifier.padding(end = 8.dp)) { IconButton({ choosing = true }) { Icon(Icons.Default.FilterList, t(R.string.filter)) } }
    }) {
        Hero { SearchField(t(R.string.search), search, { search = it }) }
        Row(Modifier.horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 4.dp), Arrangement.spacedBy(8.dp)) {
            listOf("" to R.string.all, "RTD" to R.string.ready, "Deployed" to R.string.handed_out, "due" to R.string.audit_due).forEach { (key, name) ->
                FilterChip(show == key, { show = key }, { Text(t(name)) }, shape = CircleShape)
            }
        }
        val path = if (show == "due") "hardware/audit/due-or-overdue?" else "hardware?" + if (show.isEmpty()) "" else "status=$show&"
        val by = filters.mapNotNull { (key, _, _) -> chosen[key]?.let { "$key=${it.id}&" } }.joinToString("")
        AssetList("$path${by}search=${enc(latinDigits(search))}", wait = search.isNotEmpty(), ticked = if (screen.choosing) ({ a -> screen.chosen.any { it.id == a.id } }) else null) { a ->
            if (!screen.choosing) app.open(Screen.Detail(a.id)) else if (!screen.chosen.removeAll { it.id == a.id }) screen.chosen.add(a)
        }
    }
}

@Composable
fun AssetList(path: String, wait: Boolean = false, ticked: ((Asset) -> Boolean)? = null, onClick: (Asset) -> Unit) =
    Rows(path, wait) { j -> val a = remember(j) { assetOf(j) }; AssetRow(a, ticked?.invoke(a)) { onClick(a) } }

@Composable
fun DetailScreen(id: Int) {
    val app = LocalApp.current
    val asset = load(id) { it.asset(id) }
    var showHistory by rememberSaveable { mutableStateOf(false) }
    OnScan(rememberOpenByCode())
    Page(asset.value?.tag.orEmpty(), actions = {
        asset.value?.takeIf { it.canEdit }?.let { a -> IconButton({ app.open(Screen.Edit(a)) }) { Icon(Icons.Default.Edit, t(R.string.edit)) } }
    }) {
        Show(asset) { a ->
            Column(Modifier.fillMaxSize()) {
              Hero(stripes = false) {
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(14.dp)) {
                    AssetPicture(a.image)
                    Column(Modifier.weight(1f)) {
                        if (a.manufacturer.isNotEmpty()) Text(a.manufacturer, style = MaterialTheme.typography.labelLarge)
                        Text(a.title, style = MaterialTheme.typography.titleLarge)
                    }
                }
                Row(Modifier.fillMaxWidth(), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
                    StatusChip(a, Modifier.weight(1f, fill = false))
                    // Assets people hold often have no current location; then the default one, named as such.
                    val place = a.location.ifEmpty { a.home?.let { "${t(R.string.home_location)}: ${it.name}" } ?: t(R.string.no_location) }
                    Row(Modifier.weight(1f, fill = false), Arrangement.spacedBy(4.dp), Alignment.CenterVertically) {
                        Icon(Icons.Default.Place, t(R.string.location), Modifier.size(18.dp))
                        Text(place, style = MaterialTheme.typography.bodyMedium, maxLines = 2, overflow = TextOverflow.Ellipsis)
                    }
                }
                a.holder?.let { h ->
                    Surface(onClick = { if (a.holderType == "user") app.open(Screen.Person(h)) else if (a.holderType == "asset") app.open(Screen.Detail(h.id)) }, shape = Rounded, color = LocalHeader.current.card, contentColor = LocalHeader.current.onCard, modifier = Modifier.fillMaxWidth()) {
                        Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                            if (a.holderType == "user") Initial(h.name) else Icon(if (a.holderType == "asset") Icons.Default.Devices else Icons.Default.Place, null)
                            Column { Text(t(R.string.held_by), style = MaterialTheme.typography.labelMedium); Text(h.name, style = MaterialTheme.typography.titleMedium) }
                        }
                    }
                }
              }
              Column(Modifier.weight(1f).verticalScroll(rememberScrollState()).arrive().padding(16.dp), Arrangement.spacedBy(12.dp)) {
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    val big = Modifier.weight(1f).heightIn(min = 56.dp)
                    @Composable fun Inside(icon: ImageVector, text: Int) { Icon(icon, null); Spacer(Modifier.width(8.dp)); Text(t(text)) }
                    if (a.canCheckout) Button({ app.open(Screen.Checkout(a)) }, big, shape = Rounded) { Inside(Icons.Default.PersonAdd, R.string.checkout) }
                    if (a.canCheckin) Button({ app.open(Screen.Checkin(a)) }, big, shape = Rounded) { Inside(Icons.Default.AssignmentReturn, R.string.checkin) }
                    if (a.canAudit) FilledTonalButton({ app.open(Screen.Audit(a)) }, big, shape = Rounded) { Inside(Icons.Default.FactCheck, R.string.audit) }
                }
                if (a.holderType == "user") OutlinedButton({ app.open(Screen.Handover(a)) }, Modifier.fillMaxWidth().heightIn(min = 52.dp), shape = Rounded) { Icon(Icons.Default.Description, null); Spacer(Modifier.width(8.dp)); Text(t(R.string.handover_form)) }
                val dates = mapOf("last_checkout" to R.string.last_checkout, "expected_checkin" to R.string.expected_checkin, "last_audit_date" to R.string.last_audit, "next_audit_date" to R.string.next_audit, "purchase_date" to R.string.purchased, "warranty_expires" to R.string.warranty, "asset_eol_date" to R.string.eol)
                Lines(listOf(t(R.string.serial) to a.serial, t(R.string.model) to listOf(a.model?.name.orEmpty(), a.modelNumber).filter { it.isNotEmpty() }.joinToString(" · "),
                    t(R.string.category) to a.category, t(R.string.status) to (if (a.isDeployed) a.status?.name.orEmpty() else ""), t(R.string.company) to a.company?.name.orEmpty(),
                    t(R.string.home_location) to a.home?.name.orEmpty()) +
                    a.custom.map { it.name to shownDate(it.value) } + dates.map { t(it.value) to a.dates[it.key].orEmpty() } +
                    listOf(t(R.string.supplier) to a.supplier?.name.orEmpty(), t(R.string.order) to a.order, t(R.string.cost) to a.cost, t(R.string.notes) to a.notes))
                TextButton({ showHistory = !showHistory }) { Icon(Icons.Default.History, null); Spacer(Modifier.width(8.dp)); Text(t(R.string.history)) }
                if (showHistory) History("hardware/$id/history?limit=20", a.custom.associate { it.column to it.name })
              }
            }
        }
    }
}

@Composable
private fun History(path: String, names: Map<String, String>) {
    val history = load(path) { it.get(path).optJSONArray("rows").objects() }
    history.error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
    history.value?.takeIf { it.isNotEmpty() }?.let { rows -> Panel { Column(Modifier.padding(horizontal = 16.dp, vertical = 4.dp)) { rows.forEachIndexed { i, h -> HistoryRow(h, "", names, last = i == rows.lastIndex) } } } }
}

private val pickNames = mapOf("model_id" to R.string.model, "status_id" to R.string.status, "rtd_location_id" to R.string.home_location, "company_id" to R.string.company, "supplier_id" to R.string.supplier)

private val columnNames = mapOf("asset_tag" to R.string.tag, "serial" to R.string.serial, "name" to R.string.name, "notes" to R.string.notes, "order_number" to R.string.order, "purchase_date" to R.string.purchased,
    "purchase_cost" to R.string.cost, "warranty_months" to R.string.warranty_months, "next_audit_date" to R.string.next_audit, "last_audit_date" to R.string.last_audit,
    "expected_checkin" to R.string.expected_checkin, "last_checkout" to R.string.last_checkout, "requestable" to R.string.requestable, "byod" to R.string.byod)

/** Pressing it shows what changed. [names] are the names of custom fields by column. [onPress] is for lists where a press does something else; the arrow still works there. */
@Composable
fun HistoryRow(h: JSONObject, item: String, names: Map<String, String> = emptyMap(), last: Boolean = false, onPress: (() -> Unit)? = null) {
    val changes = remember(h) { changesIn(h) }
    var open by rememberSaveable(h.optInt("id")) { mutableStateOf(false) }
    val press = onPress ?: if (changes.isEmpty()) null else ({ open = !open })
    Column(if (press == null) Modifier else Modifier.clickable(onClick = press)) {
        Row(Modifier.padding(vertical = 8.dp), Arrangement.spacedBy(12.dp)) {
            if (!LocalApp.current.legacy) Box(Modifier.padding(top = 7.dp).size(10.dp).background(MaterialTheme.colorScheme.primary, CircleShape))
            Column(Modifier.weight(1f)) {
                Text(listOf(h.str("action_type"), item, h.named("target")).filter { it.isNotEmpty() }.joinToString(" · "), style = MaterialTheme.typography.bodyLarge)
                Text(listOf(h.date("created_at"), h.named("created_by")).filter { it.isNotEmpty() }.joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                h.str("note").takeIf { it.isNotEmpty() }?.let { Text(it, style = MaterialTheme.typography.bodyMedium) }
            }
            if (changes.isNotEmpty()) IconButton({ open = !open }) { Icon(if (open) Icons.Default.ExpandLess else Icons.Default.ExpandMore, t(R.string.what_changed)) }
        }
        if (open) Column(Modifier.padding(start = 22.dp, bottom = 12.dp), Arrangement.spacedBy(8.dp)) {
            changes.forEach { c ->
                Column {
                    Text(names[c.field] ?: columnNames[c.field]?.let { t(it) } ?: c.field.replace(Regex("^_snipeit_|_\\d+$"), "").replace('_', ' ').trim().replaceFirstChar { it.uppercase() },
                        style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    @Composable fun Side(label: Int, text: String) = Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        Text(t(label), Modifier.width(48.dp), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        Text(shownDate(text).ifEmpty { t(R.string.empty_value) }, style = MaterialTheme.typography.bodyMedium)
                    }
                    Side(R.string.old_value, c.old)
                    Side(R.string.new_value, c.new)
                }
            }
        }
        if (!last) HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant)
    }
}

/** The picture of the asset, or an icon in its place. */
@Composable
private fun AssetPicture(url: String) {
    val app = LocalApp.current
    // shortcut: loaded again each time and not kept, add a cache if lists ever show pictures
    val picture by produceState<android.graphics.Bitmap?>(null, url) {
        value = if (url.isEmpty()) null else runCatching { app.api!!.picture(url)?.let { withContext(Dispatchers.IO) { smallPicture(ImageDecoder.createSource(java.nio.ByteBuffer.wrap(it)), 400) } } }.getOrNull()
    }
    val frame = Modifier.size(64.dp).clip(Rounded)
    picture?.let { Image(it.asImageBitmap(), null, frame.background(Color.White)) }
        ?: Box(frame.background(MaterialTheme.colorScheme.surfaceContainer), Alignment.Center) { Icon(Icons.Default.Devices, null, Modifier.size(36.dp), tint = MaterialTheme.colorScheme.primary) }
}

/** A form for one thing: fields, one button, and back when it worked. */
@Composable
fun ActionForm(about: String, action: String, ready: Boolean = true, save: suspend (Api) -> Unit, onScan: (String) -> Unit, content: @Composable ColumnScope.() -> Unit) {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    val done = t(R.string.done, action, about)
    OnScan(onScan)
    Page(action, bottom = {
        BigButton(action, ready, busy) {
            scope.launch {
                busy = true
                try { if (app.attempt { save(app.api!!) }) { app.changes++; app.back(); app.message = done } } finally { busy = false }
            }
        }
    }) {
        Column(Modifier.fillMaxSize()) {
            Hero { Text(about, style = MaterialTheme.typography.titleMedium) }
            Column(Modifier.weight(1f).verticalScroll(rememberScrollState()).arrive().padding(16.dp), Arrangement.spacedBy(12.dp), content = content)
        }
    }
}

private val Asset.line get() = "$tag · $title"

@Composable
fun CheckoutScreen(asset: Asset) {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    var target by remember { mutableStateOf<Pair<String, Option>?>(null) }
    var status by remember { mutableStateOf(asset.status) }
    var back by rememberSaveable { mutableStateOf("") }
    var note by rememberSaveable { mutableStateOf("") }
    ActionForm(asset.line, t(R.string.checkout), target != null && (back.isBlank() || isoDate(back) != null), save = {
        val (type, to) = target!!
        val body = JSONObject().put("checkout_to_type", type).put("assigned_$type", to.id).put("note", note)
        status?.let { s -> body.put("status_id", s.id) }
        isoDate(back)?.let { d -> body.put("expected_checkin", d) }
        it.send("POST", "hardware/${asset.id}/checkout", body)
    }, onScan = { code ->
        scope.launch { app.attempt { app.api!!.find(code).singleOrNull()?.takeIf { it.id != asset.id }?.let { target = "asset" to Option(it.id, it.line) } ?: throw ApiError(ApiError.Kind.NOT_FOUND) } }
    }) {
        TargetPicker(target) { target = it }
        Text(t(R.string.scan_parent), style = MaterialTheme.typography.bodySmall)
        Picker(t(R.string.status), "statuslabels", status) { status = it }
        DateField(t(R.string.expected_checkin), back) { back = it }
        Field(t(R.string.notes), note, { note = it }, lines = 2)
    }
}

@Composable
fun CheckinScreen(asset: Asset) {
    val app = LocalApp.current
    var status by remember { mutableStateOf(asset.status) }
    var location by remember { mutableStateOf<Option?>(null) }
    var note by rememberSaveable { mutableStateOf("") }
    val finish = t(R.string.finish_first)
    ActionForm(asset.line, t(R.string.checkin), save = { it.send("POST", "hardware/${asset.id}/checkin", checkinBody(status, location, note)) }, onScan = { app.message = finish }) {
        Text("${t(R.string.held_by)}: ${asset.holder?.name.orEmpty()}")
        Picker(t(R.string.status_after), "statuslabels", status) { status = it }
        Picker(t(R.string.location_after), "locations", location) { location = it }
        Field(t(R.string.notes), note, { note = it }, lines = 2)
    }
}

/** Fields left empty are not sent, so the server keeps or resets them by its own rules. */
private fun checkinBody(status: Option?, location: Option?, note: String) = JSONObject().put("note", note).apply {
    status?.let { put("status_id", it.id) }
    location?.let { put("location_id", it.id) }
}

private fun auditBody(location: Option?, move: Boolean, next: String, note: String) = JSONObject().put("note", note).apply {
    isoDate(next)?.let { put("next_audit_date", it) }
    location?.let { put("location_id", it.id); if (move) put("update_location", "1") }
}

@Composable
private fun AuditFields(location: Option?, setLocation: (Option?) -> Unit, move: Boolean, setMove: (Boolean) -> Unit, next: String, setNext: (String) -> Unit, note: String, setNote: (String) -> Unit) {
    Picker(t(R.string.location_now), "locations", location, setLocation)
    if (location != null) Row(verticalAlignment = Alignment.CenterVertically) {
        Switch(move, setMove); Spacer(Modifier.width(12.dp)); Text(t(R.string.move))
    }
    DateField(t(R.string.next_audit), next, onChange = setNext)
    Field(t(R.string.notes), note, setNote, lines = 2)
}

@Composable
fun AuditScreen(asset: Asset) {
    val app = LocalApp.current
    var location by remember { mutableStateOf<Option?>(null) }
    var move by rememberSaveable { mutableStateOf(false) }
    var next by rememberSaveable { mutableStateOf("") }
    var note by rememberSaveable { mutableStateOf("") }
    val finish = t(R.string.finish_first)
    ActionForm(asset.line, t(R.string.audit), next.isBlank() || isoDate(next) != null, save = { it.send("POST", "hardware/${asset.id}/audit", auditBody(location, move, next, note)) }, onScan = { app.message = finish }) {
        AuditFields(location, { location = it }, move, { move = it }, next, { next = it }, note, { note = it })
    }
}

private class Line(val code: String, val title: String, val problem: String?)

@Composable
fun BatchScreen(mode: Mode, person: Option?, ready: List<Asset>) {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    val inOrder = remember { Mutex() }
    val lines = remember { mutableStateListOf<Line>() }
    val saved = remember { mutableSetOf<Int>() }
    val pending = remember { ready.toMutableStateList() }
    var target by remember { mutableStateOf(person) }
    var status by remember { mutableStateOf<Option?>(null) }
    var location by remember { mutableStateOf<Option?>(null) }
    var move by rememberSaveable { mutableStateOf(false) }
    var next by rememberSaveable { mutableStateOf("") }
    var note by rememberSaveable { mutableStateOf("") }
    var typed by remember { mutableStateOf("") }
    var waiting by remember { mutableIntStateOf(0) }
    val unknown = t(R.string.not_found_title); val twice = t(R.string.already_scanned); val several = t(R.string.several); val who = t(R.string.choose_person_first); val badDate = t(R.string.bad_date)

    /** Saves what [find] returns, or adds a line that says why not. Returns false if a field above has to be filled first. */
    fun save(code: String, find: suspend () -> List<Asset>): Boolean {
        if (mode == Mode.CHECKOUT && target == null) { app.errorTone(); app.message = who; return false }
        if (next.isNotBlank() && isoDate(next) == null) { app.errorTone(); app.message = badDate; return false }
        // Taken now: the fields may change while earlier scans are still being saved.
        val body = when (mode) {
            Mode.CHECKOUT -> JSONObject().put("checkout_to_type", "user").put("assigned_user", target!!.id).put("note", note)
            Mode.CHECKIN -> checkinBody(status, location, note)
            Mode.AUDIT -> auditBody(location, move, next, note)
        }
        waiting++
        scope.launch {
            var title = ""
            var problem: String? = null
            try {
                inOrder.withLock {
                    val found = find()
                    val asset = found.singleOrNull()
                    title = asset?.let { "${it.tag} · ${it.title}" }.orEmpty()
                    if (asset == null) problem = if (found.isEmpty()) unknown else several
                    else if (asset.id in saved) problem = twice
                    else {
                        patiently { app.api!!.send("POST", "hardware/${asset.id}/${mode.name.lowercase()}", body) }
                        saved.add(asset.id)
                        app.changes++
                    }
                }
            } catch (e: ApiError) { problem = app.text(e) } finally { waiting-- }
            if (problem != null) app.errorTone()
            lines.add(0, Line(code, title, problem))
        }
        return true
    }
    fun scan(code: String) { save(code) { app.api!!.find(code) } }
    OnScan(::scan)
    val toList = rememberFinder(pending)

    Page(t(mode.title) + if (saved.isEmpty()) "" else " (${lines.count { it.problem == null }})", bottom = {
        if (pending.isNotEmpty()) BigButton("${t(mode.title)}: ${t(R.string.count, pending.size)}", busy = waiting > 0) {
            // Stops at the first one if the person or a date is still missing.
            while (pending.isNotEmpty() && save(pending[0].tag, pending[0].let { a -> { listOf(a) } })) pending.removeAt(0)
        }
    }) {
        LazyColumn(Modifier.fillMaxSize().arrive(), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            item {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    when (mode) {
                        Mode.CHECKOUT -> { Picker(t(R.string.person), "users", target) { target = it }; Field(t(R.string.notes), note, { note = it }) }
                        Mode.CHECKIN -> { Picker(t(R.string.status_after), "statuslabels", status) { status = it }; Picker(t(R.string.location_after), "locations", location) { location = it }; Field(t(R.string.notes), note, { note = it }) }
                        Mode.AUDIT -> AuditFields(location, { location = it }, move, { move = it }, next, { next = it }, note, { note = it })
                    }
                    ScanPrompt(t(R.string.saved_at_once))
                    SearchField(t(R.string.tag_or_serial), typed, { typed = it }, icon = Icons.Default.Check, onDone = { if (typed.isNotBlank()) { scan(typed); typed = "" } })
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        PasteButton(Modifier.weight(1f), waiting == 0, R.string.paste_help) { list -> toList(list.map { it[0] }) }
                        PhotoButton(true, Modifier.weight(1f)) { app.open(Screen.Photos(it, mode, target)) }
                    }
                    if (waiting > 0) LinearProgressIndicator(Modifier.fillMaxWidth())
                }
            }
            items(pending) { a -> Panel { Row(Modifier.padding(start = 16.dp, top = 6.dp, bottom = 6.dp), verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) { Text(a.line); a.holder?.let { Text("${t(R.string.held_by)}: ${it.name}", style = MaterialTheme.typography.bodySmall) } }
                IconButton({ pending.remove(a) }) { Icon(Icons.Default.Close, t(R.string.clear)) }
            } } }
            items(lines) { line ->
                Panel(Modifier.fillMaxWidth()) { Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                    if (line.problem == null) Icon(Icons.Default.CheckCircle, t(R.string.saved), tint = Color(0xFF1F6B2A).readable()) else Icon(Icons.Default.Error, t(R.string.failed), tint = MaterialTheme.colorScheme.error)
                    Column { Text(line.title.ifEmpty { line.code }); line.problem?.let { Text(it, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall) } }
                } }
            }
        }
    }
}

@Composable
fun PeopleScreen() {
    val app = LocalApp.current
    OnScan(rememberOpenByCode())
    Page(t(R.string.people)) { OptionList("users") { app.open(Screen.Person(it)) } }
}

@Composable
fun PersonScreen(person: Option) {
    val app = LocalApp.current
    var part by rememberSaveable { mutableIntStateOf(0) }
    OnScan(rememberOpenByCode())
    Page(person.name, bottom = { BigButton(t(R.string.hand_over)) { app.open(Screen.Batch(Mode.CHECKOUT, person)) } }) {
        ScrollableTabRow(part, edgePadding = 8.dp) {
            listOf(R.string.assets, R.string.accessories, R.string.consumables, R.string.licenses, R.string.details, R.string.history).forEachIndexed { i, name -> Tab(part == i, { part = i }, text = { Text(t(name)) }) }
        }
        when (part) {
            0 -> AssetList("users/${person.id}/assets?") { app.open(Screen.Detail(it.id)) }
            1, 2, 3 -> Stock.entries.first { it.title == listOf(R.string.accessories, R.string.consumables, R.string.licenses)[part - 1] }.let { kind ->
                Rows("users/${person.id}/${kind.path}?") { j -> StockRow(j) { app.open(Screen.StockItem(kind, j.getInt("id"))) } }
            }
            4 -> Show(load(person.id) { it.get("users/${person.id}") }) { u ->
                Column(Modifier.verticalScroll(rememberScrollState()).padding(16.dp)) {
                    Lines(listOf(R.string.username to u.str("username"), R.string.employee_number to u.str("employee_num"), R.string.job to u.str("jobtitle"), R.string.department to u.named("department"),
                        R.string.manager to u.named("manager"), R.string.location to u.named("location"), R.string.email to u.str("email"), R.string.phone to u.str("phone"), R.string.mobile to u.str("mobile"), R.string.notes to u.str("notes")).map { t(it.first) to it.second })
                }
            }
            else -> Rows("users/${person.id}/history?") { h -> Column(Modifier.padding(horizontal = 16.dp)) { HistoryRow(h, h.named("item")) } }
        }
    }
}

/** A custom field of the model's field set. */
private class Extra(j: JSONObject) {
    val label = j.str("name"); val column = j.str("db_column_name"); val element = j.str("element"); val isDate = j.str("format") == "DATE"
    val secret = j.optBoolean("field_encrypted"); val required = j.optBoolean("required")
    val choices = j.optJSONArray("field_values_array")?.let { a -> (0 until a.length()).map { plain(a.getString(it)) }.filter { it.isNotEmpty() } }.orEmpty()
}

@Composable
fun EditScreen(screen: Screen.Edit) {
    val asset = screen.asset
    val shared = screen.shared
    val tag = screen.tag
    val app = LocalApp.current
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val fields = remember {
        mutableStateMapOf("asset_tag" to (asset?.tag ?: tag), "serial" to (asset?.serial ?: screen.serial), "name" to asset?.name.orEmpty(), "notes" to asset?.notes.orEmpty(),
            "order_number" to asset?.order.orEmpty(), "purchase_cost" to asset?.cost.orEmpty(), "warranty_months" to asset?.warranty.orEmpty(),
            "purchase_date" to asset?.isoDates?.get("purchase_date").orEmpty(), "next_audit_date" to asset?.isoDates?.get("next_audit_date").orEmpty()
        ).apply { asset?.custom?.forEach { put(it.column, it.value) } }
    }
    val before = remember { fields.toMap().also { shared?.start?.fields?.let(fields::putAll) } }
    val picksBefore = remember { mapOf("model_id" to (asset?.model ?: shared?.model), "status_id" to asset?.status, "rtd_location_id" to asset?.home, "company_id" to asset?.company, "supplier_id" to asset?.supplier) }
    val picks = remember { mutableStateMapOf<String, Option?>().apply { putAll(picksBefore); shared?.start?.picks?.let(::putAll) } }
    var requestable by remember { mutableStateOf(asset?.requestable ?: shared?.start?.requestable ?: false) }
    var byod by remember { mutableStateOf(asset?.byod ?: shared?.start?.byod ?: false) }
    var codes by remember { mutableStateOf(screen.codes) }
    var reading by remember { mutableStateOf(false) }
    var picture by remember { mutableStateOf<Uri?>(null) }
    var more by rememberSaveable { mutableStateOf(false) }
    var focused by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    val done = t(R.string.saved)
    val pickField = t(R.string.tap_field_first)
    val noCode = t(R.string.no_code)
    /** Into the field the person tapped, else into the empty one the code looks right for. Never over something already there. */
    fun place(code: String) {
        if (shared != null && focused.isEmpty()) { app.message = pickField; return }
        val (text, isTag) = app.sort(code) ?: (latinDigits(code.trim()) to null)
        val empty = listOf("asset_tag", "serial").filter { fields[it].isNullOrBlank() }
        val key = focused.ifEmpty { if (isTag == null) empty.singleOrNull().orEmpty() else (if (isTag) "asset_tag" else "serial").takeIf { it in empty }.orEmpty() }
        if (key.isEmpty()) app.message = pickField else fields[key] = text
    }
    OnScan(::place)
    LaunchedEffect(codes) {
        app.learn()
        // From a photo a field is filled only if exactly one code fits it.
        val sorted = codes.mapNotNull(app::sort)
        for ((key, isTag) in listOf("asset_tag" to true, "serial" to false)) if (fields[key].isNullOrBlank()) sorted.filter { it.second == isTag }.map { it.first }.distinct().singleOrNull()?.let { fields[key] = it }
    }

    val model = picks["model_id"]
    val extras = load(model?.id) { api ->
        val set = model?.let { api.get("models/${it.id}").obj("fieldset")?.optInt("id") } ?: return@load emptyList()
        // Without the permission to see custom fields the rest of the form still works.
        try { api.send("POST", "fieldsets/$set/fields").optJSONArray("rows").objects().map(::Extra) } catch (e: ApiError) { if (e.kind == ApiError.Kind.FORBIDDEN) emptyList() else throw e }
    }
    val dateKeys = listOf("purchase_date", "next_audit_date") + extras.value.orEmpty().filter { it.isDate }.map { it.column }
    fun changed(key: String) = fields[key].orEmpty().trim() != before[key].orEmpty()
    val datesFine = dateKeys.all { !changed(it) || fields[it].isNullOrBlank() || isoDate(fields[it]!!) != null }

    val photo = remember { app.photoFile() }
    val take = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { if (it) picture = photo.second }
    val allow = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { if (it) take.launch(photo.second) }
    val choose = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { if (it != null) picture = it }

    fun save() = scope.launch {
        busy = true
        try {
            app.attempt {
                // Only what was changed is sent: the server shows some texts differently from how it stores them.
                val body = JSONObject()
                val columns = extras.value.orEmpty().map { it.column }.toSet()
                fields.keys.filter { changed(it) && (!it.startsWith("_snipeit_") || it in columns) }.forEach { key ->
                    val text = fields[key]!!.trim()
                    body.put(key, when {
                        text.isEmpty() -> JSONObject.NULL
                        key in dateKeys -> isoDate(text)
                        key == "purchase_cost" || key == "warranty_months" -> latinDigits(text)
                        else -> text
                    })
                }
                picks.forEach { (key, o) -> if (o?.id != picksBefore[key]?.id) body.put(key, o?.id ?: JSONObject.NULL) }
                if (requestable != (asset?.requestable ?: false)) body.put("requestable", requestable)
                if (byod != (asset?.byod ?: false)) body.put("byod", byod)
                if (asset == null && shared == null) body.put("asset_tag", fields["asset_tag"]!!.trim())
                if (shared != null) {
                    val names = extras.value.orEmpty().associate { it.column to it.label }
                    val summary = picks.filter { (k, o) -> o != null && o.id != picksBefore[k]?.id }.map { (k, o) -> context.getString(pickNames[k]!!) to o!!.name } +
                        body.keys().asSequence().filter { it in fields }.map { k -> (names[k] ?: columnNames[k]?.let(context::getString) ?: k) to fields[k]!! } +
                        listOf(R.string.requestable to requestable, R.string.byod to byod).filter { it.second }.map { context.getString(it.first) to "✓" }
                    shared.onDone(Template(fields.toMap(), picks.toMap(), requestable, byod, summary, body))
                    app.back()
                    return@attempt
                }
                picture?.let { uri ->
                    val jpeg = withContext(Dispatchers.IO) { ByteArrayOutputStream().also { smallPicture(ImageDecoder.createSource(context.contentResolver, uri), 1600).compress(android.graphics.Bitmap.CompressFormat.JPEG, 85, it) }.toByteArray() }
                    body.put("image", "data:image/jpeg;base64," + Base64.encodeToString(jpeg, Base64.NO_WRAP))
                }
                val answer = app.api!!.send(if (asset == null) "POST" else "PATCH", if (asset == null) "hardware" else "hardware/${asset.id}", body)
                app.changes++
                val id = answer.optJSONObject("payload")?.optInt("id") ?: 0
                when {
                    // The asset is saved by now, so a failure to read it back must not look like a failure to save.
                    screen.onAdded != null -> { runCatching { app.api!!.asset(id) }.onSuccess(screen.onAdded); app.back() }
                    asset == null -> app.replace(Screen.Detail(id))
                    else -> app.back()
                }
                app.message = done
            }
        } finally { busy = false }
    }

    val something = fields.keys.any(::changed) || picks.any { (k, o) -> o != null && o.id != picksBefore[k]?.id }
    val complete = if (shared?.adding == false) something else (shared != null || fields["asset_tag"]!!.isNotBlank()) && model != null && picks["status_id"] != null
    Page(if (shared != null) t(if (shared.adding) R.string.same_for_all else R.string.change_for_all) else asset?.tag ?: t(R.string.add), bottom = { BigButton(t(if (shared == null) R.string.save else R.string.apply), complete && datesFine && extras.value != null, busy) { save() } }) {
        Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).arrive().padding(horizontal = 16.dp, vertical = 12.dp), Arrangement.spacedBy(12.dp)) {
            @Composable fun Input(key: String, label: String, lines: Int = 1, number: Boolean = false) = Field(label, fields[key].orEmpty(), { fields[key] = it }, Modifier.onFocusChanged { if (it.isFocused) focused = key }, lines, number)
            @Composable fun Pick(key: String, label: Int, list: String) = Picker(t(label), list, picks[key]) { picks[key] = it }
            @Composable fun Date(key: String, label: String) = DateField(label, fields[key].orEmpty(), before[key].orEmpty()) { fields[key] = it }
            @Composable fun Check(label: Int, on: Boolean, set: (Boolean) -> Unit) = Row(Modifier.fillMaxWidth().toggleable(on, role = Role.Switch, onValueChange = set), verticalAlignment = Alignment.CenterVertically) { Switch(on, null); Spacer(Modifier.width(12.dp)); Text(t(label)) }

            if (shared?.adding == false) Text(t(R.string.only_filled), style = MaterialTheme.typography.bodySmall)
            if (shared == null) {
            Text(t(R.string.scan_into_field), style = MaterialTheme.typography.bodySmall)
            PhotoButton(false, busy = reading) { uris -> scope.launch { reading = true; app.attempt {
                app.learn()
                codes = readPhoto(context, uris[0]) { found -> found.mapNotNull { app.sort(it)?.second }.toSet().size == 2 }.first
                if (codes.isEmpty()) app.message = noCode
            }; reading = false } }
            if (codes.isNotEmpty()) {
                Text(t(R.string.tap_code), style = MaterialTheme.typography.bodySmall)
                codes.distinctBy { app.sort(it)?.first ?: it }.forEach { c -> SuggestionChip({ place(c) }, { Text(app.sort(c)?.first ?: c) }) }
            }
            Input("asset_tag", t(R.string.tag))
            Input("serial", t(R.string.serial))
            OutlinedButton(app::openCamera, Modifier.fillMaxWidth().heightIn(min = 52.dp), shape = Rounded) { Icon(Icons.Default.PhotoCamera, null); Spacer(Modifier.width(8.dp)); Text(t(R.string.scan_camera)) }
            }
            Pick("model_id", R.string.model, "models")
            extras.error?.let { Text(it, color = MaterialTheme.colorScheme.error); TextButton(extras.retry) { Text(t(R.string.retry)) } }
            extras.value?.forEach { f ->
                val label = f.label + if (f.required) " *" else ""
                val value = fields[f.column].orEmpty()
                when {
                    f.secret -> Text("$label: ${t(R.string.secret_field)}", style = MaterialTheme.typography.bodySmall)
                    f.isDate -> Date(f.column, label)
                    f.element == "checkbox" -> Choices(label, f.choices, value.split(",").map { it.trim() }.filter { it.isNotEmpty() }, true) { fields[f.column] = it.joinToString(", ") }
                    f.choices.isNotEmpty() -> Choices(label, f.choices, listOf(value), false) { fields[f.column] = it.firstOrNull().orEmpty() }
                    else -> Input(f.column, label, if (f.element.endsWith("textarea")) 2 else 1)
                }
            }
            Pick("status_id", R.string.status, "statuslabels")
            if (shared == null) Input("name", t(R.string.name))
            Pick("rtd_location_id", R.string.home_location, "locations")
            Input("notes", t(R.string.notes), 2)
            TextButton({ more = !more }) { Icon(if (more) Icons.Default.ExpandLess else Icons.Default.ExpandMore, null); Spacer(Modifier.width(8.dp)); Text(t(R.string.more)) }
            if (more) {
                Pick("company_id", R.string.company, "companies")
                Pick("supplier_id", R.string.supplier, "suppliers")
                Input("order_number", t(R.string.order))
                Date("purchase_date", t(R.string.purchased))
                Input("purchase_cost", t(R.string.cost), number = true)
                Input("warranty_months", t(R.string.warranty_months), number = true)
                Date("next_audit_date", t(R.string.next_audit))
                if (shared?.adding != false) {
                    Check(R.string.requestable, requestable) { requestable = it }
                    Check(R.string.byod, byod) { byod = it }
                }
                if (shared == null) Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedButton({ allow.launch(android.Manifest.permission.CAMERA) }, Modifier.weight(1f)) { Text(t(R.string.take_photo)) }
                    OutlinedButton({ choose.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) }, Modifier.weight(1f)) { Text(t(R.string.choose_picture)) }
                }
                if (picture != null) Text(t(R.string.picture_ready))
            }
            Spacer(Modifier.height(8.dp))
        }
    }
}

@Composable
private fun Choices(label: String, choices: List<String>, chosen: List<String>, several: Boolean, onChange: (List<String>) -> Unit) {
    Text(label, style = MaterialTheme.typography.labelMedium)
    @OptIn(ExperimentalLayoutApi::class)
    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        choices.forEach { c ->
            FilterChip(c in chosen, { onChange(if (c in chosen) chosen - c else if (several) choices.filter { it in chosen || it == c } else listOf(c)) }, { Text(c) })
        }
    }
}

@Composable
fun SettingsScreen() {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    var leaving by remember { mutableStateOf(false) }
    Page(t(R.string.settings)) {
        Column(Modifier.fillMaxSize()) {
          Hero {
            Row(horizontalArrangement = Arrangement.spacedBy(12.dp), verticalAlignment = Alignment.CenterVertically) {
                Initial(app.userName)
                Column { Text(app.userName, style = MaterialTheme.typography.titleLarge); Text(app.api?.server.orEmpty(), style = MaterialTheme.typography.bodyMedium) }
            }
          }
          Column(Modifier.weight(1f).verticalScroll(rememberScrollState()).arrive().padding(16.dp), Arrangement.spacedBy(12.dp)) {
            Text(t(R.string.this_device), style = MaterialTheme.typography.titleMedium)
            SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) {
                SegmentedButton(!app.isPhone, { app.choosePhone(false) }, SegmentedButtonDefaults.itemShape(0, 2)) { Text(t(R.string.pda)) }
                SegmentedButton(app.isPhone, { app.choosePhone(true) }, SegmentedButtonDefaults.itemShape(1, 2)) { Text(t(R.string.phone_device)) }
            }
            Text(t(if (app.isPhone) R.string.phone_help else if (app.hasScanner) R.string.pda_help else R.string.no_scan_key), style = MaterialTheme.typography.bodySmall)
            Text(t(R.string.look), style = MaterialTheme.typography.titleMedium)
            SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) {
                listOf("" to R.string.look_auto, "light" to R.string.look_light, "dark" to R.string.look_dark).forEachIndexed { i, (key, name) ->
                    SegmentedButton(app.look == key, { app.chooseLook(key) }, SegmentedButtonDefaults.itemShape(i, 3)) { Text(t(name)) }
                }
            }
            Text(t(R.string.theme), style = MaterialTheme.typography.titleMedium)
            SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) {
                SegmentedButton(!app.legacy, { app.chooseLegacy(false) }, SegmentedButtonDefaults.itemShape(0, 2)) { Text(t(R.string.theme_new)) }
                SegmentedButton(app.legacy, { app.chooseLegacy(true) }, SegmentedButtonDefaults.itemShape(1, 2)) { Text(t(R.string.theme_legacy)) }
            }
            Text(t(R.string.dates), style = MaterialTheme.typography.titleMedium)
            SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) {
                // Four fit side by side only without the tick.
                Dates.entries.forEachIndexed { i, d -> SegmentedButton(dateStyle == d, { app.chooseDates(d) }, SegmentedButtonDefaults.itemShape(i, Dates.entries.size), icon = {}) { Text(t(d.title), maxLines = 1) } }
            }
            if (dateStyle != Dates.SITE) Text(shownDate(java.time.LocalDate.now().toString()), style = MaterialTheme.typography.bodySmall)
            if (app.canSetLanguage) {
                Text(t(R.string.language), style = MaterialTheme.typography.titleMedium)
                SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) {
                    listOf("en" to "English", "fa" to "فارسی").forEachIndexed { i, (key, name) ->
                        SegmentedButton(LocalContext.current.resources.configuration.locales[0].language == key, { app.language = key }, SegmentedButtonDefaults.itemShape(i, 2)) { Text(name) }
                    }
                }
            }
            Spacer(Modifier.height(8.dp))
            OutlinedButton({
                leaving = true
                // The token is cancelled on the server too, but signing out must work without a network.
                scope.launch { runCatching { app.api?.send("POST", "logout") }; app.signOut() }
            }, Modifier.fillMaxWidth().heightIn(min = 52.dp), enabled = !leaving, shape = Rounded) { Text(t(R.string.sign_out)) }
            Text("Snipe Scan ${BuildConfig.VERSION_NAME}", style = MaterialTheme.typography.bodySmall)
          }
        }
    }
}
