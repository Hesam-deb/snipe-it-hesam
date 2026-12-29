package io.github.snipescan

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import org.json.JSONObject

/** Things counted by number instead of by tag. [path] is their name in the API and in label addresses. */
enum class Stock(val path: String, val title: Int) {
    ACCESSORY("accessories", R.string.accessories), CONSUMABLE("consumables", R.string.consumables),
    COMPONENT("components", R.string.components), LICENSE("licenses", R.string.licenses);

    val canCheckout get() = this == ACCESSORY || this == CONSUMABLE
}

/** Any list of the API as rows, with the next part loaded at the end. */
@Composable
fun Rows(path: String, wait: Boolean = false, row: @Composable (JSONObject) -> Unit) {
    val app = LocalApp.current
    val size = 30
    var rest by remember(path) { mutableStateOf<List<JSONObject>>(emptyList()) }
    val first = load(path) { api ->
        if (wait) delay(300)
        val j = api.get("$path&limit=$size&offset=0")
        rest = emptyList()
        j.optInt("total") to j.optJSONArray("rows").objects()
    }
    Show(first) { (total, rows) ->
        if (rows.isEmpty()) return@Show Empty(t(R.string.nothing))
        val all = rows + rest
        LazyColumn(Modifier.arrive(), contentPadding = PaddingValues(vertical = 8.dp)) {
            items(all.size) { row(all[it]) }
            if (all.size < total) item(all.size) {
                var failed by remember { mutableStateOf(false) }
                LaunchedEffect(failed) {
                    if (!failed) failed = !app.attempt {
                        val next = app.api!!.get("$path&limit=$size&offset=${all.size}").optJSONArray("rows").objects()
                        // An empty part means the total was wrong; asking again would never end.
                        if (next.isEmpty()) throw ApiError(ApiError.Kind.SERVER)
                        rest = rest + next
                    }
                }
                Box(Modifier.fillMaxWidth().padding(16.dp), Alignment.Center) { if (failed) TextButton({ failed = false }) { Text(t(R.string.retry)) } else CircularProgressIndicator() }
            }
        }
    }
}

@Composable
fun StockRow(item: JSONObject, onClick: () -> Unit) {
    Panel(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp), onClick) {
        Row(Modifier.padding(14.dp), Arrangement.spacedBy(12.dp), Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Text(item.str("name"), style = MaterialTheme.typography.titleMedium)
                Text(listOf(item.named("category"), item.named("location")).filter { it.isNotEmpty() }.joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                if (!item.isNull("remaining")) Text(t(R.string.left, item.optInt("remaining"), item.total()), style = MaterialTheme.typography.bodyMedium)
            }
            if (!item.isNull("remaining")) Left(item, 40.dp)
        }
    }
}

/** A ring that shows how much is left. The numbers stand next to it as text. */
@Composable
private fun Left(item: JSONObject, size: Dp) {
    val part = if (item.total() > 0) item.optInt("remaining") / item.total().toFloat() else 0f
    CircularProgressIndicator({ part.coerceIn(0f, 1f) }, Modifier.size(size), strokeWidth = 5.dp,
        color = (if (part > .2f) Color(0xFF0B6B5E) else Color(0xFFB3261E)).readable(), trackColor = MaterialTheme.colorScheme.surfaceContainerHighest)
}

fun JSONObject.named(key: String) = obj(key)?.str("name").orEmpty()
private fun JSONObject.total() = if (has("seats")) optInt("seats") else optInt("qty")

@Composable
fun StockScreen(kind: Stock) {
    val app = LocalApp.current
    var search by rememberSaveable { mutableStateOf("") }
    OnScan(rememberOpenByCode())
    Page(t(kind.title)) {
        Hero { SearchField(t(R.string.search), search, { search = it }) }
        Rows("${kind.path}?search=${enc(latinDigits(search))}", search.isNotEmpty()) { StockRow(it) { app.open(Screen.StockItem(kind, it.getInt("id"))) } }
    }
}

@Composable
fun StockItemScreen(kind: Stock, id: Int) {
    val app = LocalApp.current
    val scope = rememberCoroutineScope()
    val item = load(kind, id) { it.get("${kind.path}/$id") }
    var returning by remember { mutableStateOf<JSONObject?>(null) }
    val saved = t(R.string.saved)
    OnScan(rememberOpenByCode())
    returning?.let { held ->
        AlertDialog({ returning = null }, title = { Text(t(R.string.checkin)) }, text = { Text(held.named("assigned_to")) },
            dismissButton = { TextButton({ returning = null }) { Text(t(R.string.close)) } },
            confirmButton = { TextButton({
                returning = null
                scope.launch { if (app.attempt { app.api!!.send("POST", "accessories/${held.getInt("id")}/checkin") }) { app.changes++; app.message = saved } }
            }) { Text(t(R.string.checkin)) } })
    }
    Page(t(kind.title)) {
        Show(item) { j ->
            Column(Modifier.fillMaxSize()) {
              Hero {
                Text(j.str("name"), style = MaterialTheme.typography.headlineSmall)
                if (!j.isNull("remaining")) Text(t(R.string.left, j.optInt("remaining"), j.total()), style = MaterialTheme.typography.titleMedium)
              }
              Column(Modifier.weight(1f).verticalScroll(rememberScrollState()).arrive().padding(16.dp), Arrangement.spacedBy(12.dp)) {
                if (kind.canCheckout && j.optInt("remaining") > 0 && j.obj("available_actions")?.optBoolean("checkout") == true)
                    Button({ app.open(Screen.StockCheckout(kind, id, j.str("name"), j.optInt("remaining"))) }, Modifier.fillMaxWidth().heightIn(min = 56.dp), shape = Rounded) { Text(t(R.string.checkout)) }
                Lines(listOf(
                    R.string.category to j.named("category"), R.string.manufacturer to j.named("manufacturer"), R.string.model to j.str("model_number"), R.string.serial to j.str("serial"),
                    R.string.company to j.named("company"), R.string.location to j.named("location"), R.string.supplier to j.named("supplier"),
                    R.string.order to (j.optJSONArray("orders")?.let { o -> (0 until o.length()).joinToString { o.optString(it) } } ?: j.str("order_number")),
                    R.string.purchased to j.date("purchase_date"), R.string.cost to j.str("purchase_cost"), R.string.expires to j.date("expiration_date"), R.string.notes to j.str("notes"),
                ).map { t(it.first) to it.second })
                if (kind == Stock.ACCESSORY) {
                    Text(t(R.string.held_by), style = MaterialTheme.typography.titleMedium)
                    val held = load(id, "held") { it.get("accessories/$id/checkedout?limit=500").optJSONArray("rows").objects() }
                    held.error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
                    held.value?.forEach { h ->
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) { Text(h.named("assigned_to")); Text(h.date("created_at"), style = MaterialTheme.typography.bodySmall) }
                            if (h.obj("available_actions")?.optBoolean("checkin") == true) TextButton({ returning = h }) { Text(t(R.string.checkin)) }
                        }
                        HorizontalDivider()
                    }
                }
              }
            }
        }
    }
}

@Composable
fun StockCheckoutScreen(kind: Stock, id: Int, name: String, remaining: Int) {
    val app = LocalApp.current
    var target by remember { mutableStateOf<Pair<String, Option>?>(null) }
    var count by rememberSaveable { mutableStateOf("1") }
    var note by rememberSaveable { mutableStateOf("") }
    val finish = t(R.string.finish_first)
    val number = latinDigits(count.trim()).toIntOrNull()?.takeIf { it in 1..remaining }
    ActionForm(name, t(R.string.checkout), target != null && number != null, save = {
        val body = JSONObject().put("checkout_qty", number).put("note", note)
        // Consumables go to people only and use another field name.
        if (kind == Stock.CONSUMABLE) body.put("assigned_to", target!!.second.id) else body.put("assigned_${target!!.first}", target!!.second.id)
        it.send("POST", "${kind.path}/$id/checkout", body)
    }, onScan = { app.message = finish }) {
        if (kind == Stock.CONSUMABLE) Picker(t(R.string.person), "users", target?.second) { o -> target = o?.let { "user" to it } }
        else TargetPicker(target) { target = it }
        Field(t(R.string.how_many, remaining), count, { count = it }, number = true)
        Field(t(R.string.notes), note, { note = it }, lines = 2)
    }
}

@Composable
fun ActivityScreen() {
    val app = LocalApp.current
    OnScan(rememberOpenByCode())
    Page(t(R.string.activity)) {
        Rows("reports/activity?order=desc&sort=created_at") { h ->
            val asset = h.obj("item")?.takeIf { it.str("type") == "asset" }
            Column(Modifier.fillMaxWidth().clickable(asset != null) { app.open(Screen.Detail(asset!!.getInt("id"))) }.padding(horizontal = 16.dp, vertical = 4.dp)) { HistoryRow(h, h.named("item")) }
        }
    }
}
