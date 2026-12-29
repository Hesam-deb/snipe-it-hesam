package io.github.snipescan

import android.content.Context
import android.graphics.Bitmap
import android.graphics.Color
import android.graphics.ImageDecoder
import android.graphics.Matrix
import android.graphics.Rect
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.selection.toggleable
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.PhotoLibrary
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.async
import kotlinx.coroutines.awaitAll
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.delay
import kotlinx.coroutines.withContext
import zxingcpp.BarcodeReader

/** One picked photo: the codes in it and the assets they mean. */
class Photo(val uri: Uri) {
    var small by mutableStateOf<Bitmap?>(null)
    var codes by mutableStateOf<List<String>>(emptyList())
    var assets by mutableStateOf<List<Asset>>(emptyList())
    var problem by mutableStateOf<String?>(null)
    var done by mutableStateOf(false)
}

/** Decoded upright and no larger than [longest] on its long side. */
fun smallPicture(source: ImageDecoder.Source, longest: Int): Bitmap = ImageDecoder.decodeBitmap(source) { decoder, info, _ ->
    val scale = longest.toFloat() / maxOf(info.size.width, info.size.height)
    if (scale < 1) decoder.setTargetSize((info.size.width * scale).toInt().coerceAtLeast(1), (info.size.height * scale).toInt().coerceAtLeast(1))
    decoder.allocator = ImageDecoder.ALLOCATOR_SOFTWARE
}

/** Without the product codes of a box (EAN, UPC), which no asset is known by, and without ITF, which the reader sees in plain noise. */
private val labelFormats = setOf(BarcodeReader.Format.CODE_128, BarcodeReader.Format.CODE_39, BarcodeReader.Format.CODE_93, BarcodeReader.Format.QR_CODE, BarcodeReader.Format.DATA_MATRIX)

private fun labels(photo: Bitmap): List<String> =
    BarcodeReader().apply { options = BarcodeReader.Options().apply { formats = labelFormats; tryHarder = true; tryRotate = true; tryInvert = false; tryDownscale = true; maxNumberOfSymbols = 30 } }
        .read(photo).mapNotNull { it.text?.trim() }.filter { it.isNotEmpty() }

/**
 * Every label code in the photo, read on the device, and a small copy of the photo for the list.
 * The slow second look, for small and blurred codes, is only done if the codes of the first are not [enough].
 */
suspend fun readPhoto(context: Context, uri: Uri, enough: suspend (List<String>) -> Boolean): Pair<List<String>, Bitmap> = withContext(Dispatchers.Default) {
    // A label is a small part of a photo, so nearly all of the detail is kept.
    val photo = smallPicture(ImageDecoder.createSource(context.contentResolver, uri), 4000)
    // The reader follows straight and slightly tilted bars only; a second look, turned by half a right angle, finds the rest.
    val turn = Matrix().apply { setScale(.75f, .75f); postRotate(45f) }
    val turned = Bitmap.createBitmap(photo, 0, 0, photo.width, photo.height, turn, true)
    val straight = async { labels(photo) }
    var codes = (labels(turned) + straight.await()).distinct()
    if (turned !== photo) turned.recycle()
    if (!enough(codes)) codes = (codes + closeLook(photo)).distinct()
    val scale = 240f / maxOf(photo.width, photo.height)
    val small = Bitmap.createScaledBitmap(photo, (photo.width * scale).toInt().coerceAtLeast(1), (photo.height * scale).toInt().coerceAtLeast(1), true)
    if (small !== photo) photo.recycle()
    codes to small
}

/** Four overlapping parts, each enlarged and sharpened. Two at a time, to stay within a small device's memory. */
private suspend fun closeLook(photo: Bitmap): List<String> = coroutineScope {
    val over = 250
    val (w, h) = photo.width to photo.height
    val parts = listOf(0 to h / 2 + over, h / 2 - over to h).flatMap { (y0, y1) -> listOf(0 to w / 2 + over, w / 2 - over to w).map { (x0, x1) ->
        Rect(x0.coerceAtLeast(0), y0.coerceAtLeast(0), x1.coerceAtMost(w), y1.coerceAtMost(h))
    } }
    parts.chunked(2).flatMap { pair ->
        pair.map { r -> async {
            val part = Bitmap.createBitmap(photo, r.left, r.top, r.width(), r.height(), Matrix().apply { setScale(1.5f, 1.5f) }, true)
            val sharp = sharpen(part)
            if (part !== photo) part.recycle()
            labels(sharp).also { sharp.recycle() }
        } }.awaitAll().flatten()
    }
}

/** Gray, with the difference to its surroundings made three times as strong. */
private fun sharpen(source: Bitmap): Bitmap {
    val (w, h) = source.width to source.height
    val gray = ByteArray(w * h)
    val row = IntArray(w)
    for (y in 0 until h) { source.getPixels(row, 0, w, 0, y, w, 1); for (x in 0 until w) gray[y * w + x] = (row[x] shr 8).toByte() }
    val soft = gray.copyOf()
    repeat(2) { blur(soft, w, h, 1, w); blur(soft, h, w, w, 1) }
    val out = Bitmap.createBitmap(w, h, Bitmap.Config.ARGB_8888)
    for (y in 0 until h) {
        for (x in 0 until w) {
            val i = y * w + x
            val v = (3 * (gray[i].toInt() and 255) - 2 * (soft[i].toInt() and 255)).coerceIn(0, 255)
            row[x] = Color.rgb(v, v, v)
        }
        out.setPixels(row, 0, w, 0, y, w, 1)
    }
    return out
}

/** Average of 7 neighbours along lines of [length] pixels that lie [step] apart; the [count] lines start [next] apart. */
private fun blur(pixels: ByteArray, length: Int, count: Int, step: Int, next: Int) {
    val line = IntArray(length)
    for (n in 0 until count) {
        val start = n * next
        for (i in 0 until length) line[i] = pixels[start + i * step].toInt() and 255
        var sum = 0
        for (i in -3..3) sum += line[i.coerceIn(0, length - 1)]
        for (i in 0 until length) {
            pixels[start + i * step] = (sum / 7).toByte()
            sum += line[(i + 4).coerceAtMost(length - 1)] - line[(i - 3).coerceAtLeast(0)]
        }
    }
}

/** Reads the photo and looks its codes up. Failures stay with the photo, so one bad photo does not stop the rest. */
private suspend fun App.look(context: Context, photo: Photo) {
    try {
        val asked = mutableSetOf<String>()
        suspend fun ask(codes: List<String>) = codes.filter { asked.add(it) }.forEach { code ->
            val found = try { patiently { api!!.find(code) } } catch (e: ApiError) {
                when (e.kind) {
                    // A label of another server, or an asset that is gone, says nothing about the other codes.
                    ApiError.Kind.OTHER_SERVER, ApiError.Kind.NOT_FOUND -> photo.problem = text(e)
                    ApiError.Kind.LINK -> Unit
                    else -> throw e
                }
                emptyList()
            }
            photo.assets = (photo.assets + found).distinctBy { it.id }
        }
        learn()
        val (codes, small) = readPhoto(context, photo.uri) { ask(it); photo.assets.isNotEmpty() }
        ask(codes)
        photo.codes = codes
        photo.small = small
        if (photo.assets.isNotEmpty()) photo.problem = null
    } catch (e: CancellationException) {
        throw e
    } catch (e: Exception) {
        photo.problem = text(e)
    }
    photo.done = true
}

/** Long lists make many requests; when the server asks to slow down, wait and go on. */
suspend fun <T> patiently(block: suspend () -> T): T {
    repeat(6) { try { return block() } catch (e: ApiError) { if (e.kind != ApiError.Kind.BUSY) throw e; delay(15_000) } }
    return block()
}

@Composable
fun PhotoButton(several: Boolean, modifier: Modifier = Modifier, busy: Boolean = false, onPick: (List<Uri>) -> Unit) {
    val images = PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)
    val many = rememberLauncherForActivityResult(ActivityResultContracts.PickMultipleVisualMedia()) { if (it.isNotEmpty()) onPick(it) }
    val one = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { if (it != null) onPick(listOf(it)) }
    OutlinedButton({ if (several) many.launch(images) else one.launch(images) }, modifier.fillMaxWidth().heightIn(min = 52.dp), enabled = !busy, shape = Rounded, contentPadding = PaddingValues(8.dp), colors = ButtonDefaults.outlinedButtonColors(MaterialTheme.colorScheme.surfaceContainer)) {
        if (busy) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp) else Icon(Icons.Default.PhotoLibrary, null); Spacer(Modifier.width(8.dp)); Text(t(R.string.from_photos))
    }
}

/** What was found in the photos. Nothing is saved here: the ticked assets and the new devices go on to the screens that save. */
@Composable
fun PhotosScreen(screen: Screen.Photos) {
    val app = LocalApp.current
    val context = LocalContext.current
    val photos = screen.photos
    val off = screen.unticked
    LaunchedEffect(Unit) { photos.filter { !it.done }.forEach { app.look(context, it) } }
    OnScan(rememberOpenByCode())
    val chosen = photos.flatMap { it.assets }.distinctBy { it.id }.filter { it.id !in off }
    val reading = photos.any { !it.done }
    val codesIn = t(R.string.codes_in_photo)
    /** Photos of devices the server does not know, with the codes in them. */
    val fresh = photos.filter { it.done && it.assets.isEmpty() && it.problem == null }.mapNotNull { p ->
        val sorted = p.codes.mapNotNull(app::sort)
        photoRow(sorted)?.let { row -> row to sorted.map { it.first }.distinct() }
    }
    Page(t(R.string.from_photos), bottom = {
        Column(Modifier.padding(16.dp), Arrangement.spacedBy(8.dp)) {
            Text(if (reading) t(R.string.reading_photos, photos.count { it.done }, photos.size) else t(R.string.chosen, chosen.size))
            @Composable fun RowScope.Act(text: String, ready: Boolean, go: () -> Unit) = Button(go, Modifier.weight(1f).heightIn(min = 52.dp), enabled = !reading && ready, shape = Rounded, contentPadding = PaddingValues(4.dp)) { Text(text, textAlign = TextAlign.Center) }
            fun fill(list: Screen.AddMany) = fresh.forEach { (row, codes) ->
                if (list.rows.none { row.tag.isNotEmpty() && it.tag.equals(row.tag, true) || row.serial.isNotEmpty() && it.serial.equals(row.serial, true) }) {
                    list.rows.add(row)
                    // The person has to pick then; pressing the row opens it.
                    if (row.tag.isEmpty() || row.serial.isEmpty()) list.problems[row] = codesIn.format(codes.joinToString(" · "))
                }
            }
            val addToList = t(R.string.add_to_list)
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                when (val into = screen.into) {
                    is Screen.AddMany -> Act("$addToList: ${fresh.size}", fresh.isNotEmpty()) { fill(into); app.back() }
                    is Screen.EditMany -> Act("$addToList: ${chosen.size}", chosen.isNotEmpty()) { into.assets.addAll(chosen.filter { a -> into.assets.none { it.id == a.id } }); app.back() }
                    else -> {
                        (screen.mode?.let { listOf(it) } ?: Mode.entries).forEach { m -> Act(t(m.title), chosen.isNotEmpty()) { app.replace(Screen.Batch(m, screen.person, chosen)) } }
                        if (screen.mode == null) Act(t(R.string.edit), chosen.isNotEmpty()) { app.replace(Screen.EditMany(chosen)) }
                    }
                }
            }
            if (screen.into == null && screen.mode == null && fresh.isNotEmpty()) Row { Act("${t(R.string.add_many)}: ${fresh.size}", true) { app.replace(app.addMany().also(::fill)) } }
        }
    }) {
        if (reading) LinearProgressIndicator({ photos.count { it.done } / photos.size.toFloat() }, Modifier.fillMaxWidth())
        LazyColumn(Modifier.arrive(), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) { items(photos) { p -> PhotoRow(p, off) } }
    }
}

@Composable
private fun PhotoRow(photo: Photo, off: MutableList<Int>) {
    val app = LocalApp.current
    Panel { Row(Modifier.fillMaxWidth().padding(12.dp), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
        val shape = Modifier.size(80.dp).clip(RoundedCornerShape(12.dp))
        photo.small?.let { Image(it.asImageBitmap(), null, shape, contentScale = ContentScale.Crop) } ?: Box(shape, Alignment.Center) { if (!photo.done) CircularProgressIndicator(Modifier.size(24.dp)) }
        Column(Modifier.weight(1f)) {
            photo.assets.forEach { a ->
                val on = a.id !in off
                Row(Modifier.fillMaxWidth().toggleable(on, role = Role.Checkbox) { if (it) off.remove(a.id) else off.add(a.id) }, verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text(a.tag, style = MaterialTheme.typography.titleMedium)
                        Text(a.title, style = MaterialTheme.typography.bodyMedium)
                        a.holder?.let { Text("${t(R.string.held_by)}: ${it.name}", style = MaterialTheme.typography.bodySmall) }
                    }
                    Checkbox(on, null)
                }
            }
            photo.problem?.let { Text(it, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodyMedium) }
            if (photo.done && photo.assets.isEmpty()) {
                if (photo.codes.isEmpty()) { if (photo.problem == null) Text(t(R.string.no_code)) }
                else {
                    Text(photo.codes.map { app.sort(it)?.first ?: it }.distinct().joinToString("\n"), style = MaterialTheme.typography.bodyMedium)
                    TextButton({ app.open(Screen.Edit(codes = photo.codes, onAdded = { photo.assets = listOf(it); photo.problem = null })) }) { Text(t(R.string.add_with_tag)) }
                }
            }
        }
    } }
}
