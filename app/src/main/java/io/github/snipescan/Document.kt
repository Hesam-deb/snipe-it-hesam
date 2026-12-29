package io.github.snipescan

import android.content.ActivityNotFoundException
import android.graphics.Bitmap
import android.graphics.Color
import android.graphics.pdf.PdfRenderer
import android.os.ParcelFileDescriptor
import androidx.compose.foundation.ExperimentalFoundationApi
import androidx.compose.foundation.Image
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.gestures.rememberTransformableState
import androidx.compose.foundation.gestures.transformable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.OpenInNew
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withContext
import java.io.File

private const val MAX_ZOOM = 3f

/** Android's own PDF drawing. It can only have one page open at a time, hence the lock. */
private class Pdf(file: File) {
    private val renderer = PdfRenderer(ParcelFileDescriptor.open(file, ParcelFileDescriptor.MODE_READ_ONLY))
    private val lock = Mutex()
    private var closed = false
    val pages = renderer.pageCount

    suspend fun page(index: Int, width: Int): Bitmap? = withContext(Dispatchers.IO) {
        lock.withLock {
            if (closed) return@withLock null
            renderer.openPage(index).use { p ->
                Bitmap.createBitmap(width, width * p.height / p.width, Bitmap.Config.ARGB_8888).also {
                    it.eraseColor(Color.WHITE)
                    p.render(it, null, null, PdfRenderer.Page.RENDER_MODE_FOR_DISPLAY)
                }
            }
        }
    }

    suspend fun close() = lock.withLock { if (!closed) { closed = true; renderer.close() } }
}

@Composable
fun HandoverScreen(asset: Asset) {
    val app = LocalApp.current
    val noForm = t(R.string.no_handover)
    val noViewer = t(R.string.no_pdf_viewer)
    OnScan(rememberOpenByCode())
    val file = load(asset.id) { api ->
        // Only the customized Snipe-IT has handover forms.
        val bytes = try { api.pdf("hardware/${asset.id}/handover-form") } catch (e: ApiError) {
            throw if (e.kind == ApiError.Kind.NOT_FOUND) ApiError(ApiError.Kind.SERVER, noForm) else e
        }
        withContext(Dispatchers.IO) { app.saveDocument("handover-${asset.id}", bytes) }
    }
    Page("${t(R.string.handover_form)} · ${asset.tag}", actions = {
        file.value?.let { f ->
            IconButton({ try { app.openElsewhere(f) } catch (e: ActivityNotFoundException) { app.message = noViewer } }) {
                Icon(Icons.AutoMirrored.Filled.OpenInNew, t(R.string.open_elsewhere))
            }
        }
    }) { Show(file) { PdfPages(it) } }
}

@OptIn(ExperimentalFoundationApi::class)
@Composable
private fun PdfPages(file: File) {
    val opened = load(file) { withContext(Dispatchers.IO) { Pdf(file) } }
    Show(opened) { pdf ->
        LaunchedEffect(pdf) { try { kotlinx.coroutines.awaitCancellation() } finally { withContext(kotlinx.coroutines.NonCancellable) { pdf.close() } } }
        var zoom by remember { mutableFloatStateOf(1f) }
        val pinch = rememberTransformableState { change, _, _ -> zoom = (zoom * change).coerceIn(1f, MAX_ZOOM) }
        BoxWithConstraints(Modifier.fillMaxSize().transformable(pinch, canPan = { false })) {
            val full = maxWidth
            // Drawn once at the largest useful size, so zooming in stays sharp.
            val pixels = with(LocalDensity.current) { (full.toPx() * 2.5f).toInt() }
            val sideways = rememberScrollState()
            LazyColumn(
                Modifier.fillMaxSize().horizontalScroll(sideways).width(full * zoom)
                    .pointerInput(Unit) { detectTapGestures(onDoubleTap = { zoom = if (zoom > 1f) 1f else 2f }) },
                verticalArrangement = Arrangement.spacedBy(8.dp),
            ) {
                items(pdf.pages) { index ->
                    val picture by produceState<Bitmap?>(null, pdf, index) { value = pdf.page(index, pixels) }
                    picture?.let { Image(it.asImageBitmap(), t(R.string.page, index + 1, pdf.pages), Modifier.fillMaxWidth().aspectRatio(it.width.toFloat() / it.height)) }
                        ?: Box(Modifier.fillMaxWidth().aspectRatio(.707f), Alignment.Center) { CircularProgressIndicator() }
                }
            }
        }
    }
}
