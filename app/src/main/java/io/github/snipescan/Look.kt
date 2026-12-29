package io.github.snipescan

import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.tween
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.QrCodeScanner
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.*
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.Font
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.LayoutDirection
import androidx.compose.ui.unit.dp

/** The app's own colour, until a site has told us its colour. */
private val Own = Color(0xFF1F5A7A)
private val Night = Color(0xFF12171A)
/** The scan line of the app icon. */
private val Amber = Color(0xFFFFC107)
/** Widths of the bars in the app icon. */
private val bars = listOf(4f, 2f, 6f, 2f, 4f, 2f, 6f)

val Rounded = RoundedCornerShape(16.dp)

fun contrast(a: Color, b: Color): Float { val (low, high) = listOf(a.luminance(), b.luminance()).sorted(); return (high + .05f) / (low + .05f) }

/** This colour, moved towards [to] in small steps until it can be read on [on]. */
private fun Color.until(on: Color, to: Color, enough: Float = 4.5f): Color = (0..20).map { lerp(this, to, it / 20f) }.first { contrast(it, on) >= enough || it == to }

/** The header and everything on it. All of it comes from one colour, whatever a site has chosen, and stays readable. */
class Header(site: Color, dark: Boolean, legacy: ColorScheme? = null) {
    private val base = if (dark) lerp(site, Night, .45f) else site
    /** White, unless the colour is a light one such as yellow. */
    val text = legacy?.onSurface ?: if (contrast(base, Color.White) >= 3f) Color.White else Color(0xFF14191C)
    private val away = if (text == Color.White) Color.Black else Color.White
    val top = legacy?.background ?: base.until(text, away)
    val bottom = legacy?.background ?: lerp(top, away, .22f)
    val card = legacy?.primaryContainer ?: lerp(top, away, .36f)
    val onCard = legacy?.onPrimaryContainer ?: text
    val button = site.until(Color.White, Color.Black)
    val line = if (contrast(Amber, card) >= 2f) Amber else text
}

/** The colours of 0.2.1, the same on every site. */
fun legacyPalette(dark: Boolean): ColorScheme = if (dark) darkColorScheme(
    primary = Color(0xFF8CCDF0), onPrimary = Color(0xFF00344B), primaryContainer = Color(0xFF124C67), onPrimaryContainer = Color(0xFFC6E8FB),
    secondaryContainer = Color(0xFF374955), onSecondaryContainer = Color(0xFFD3E5F2),
    background = Color(0xFF101518), surface = Color(0xFF101518), surfaceContainer = Color(0xFF1B2226), surfaceContainerHigh = Color(0xFF252D32),
    surfaceContainerHighest = Color(0xFF2F383D), surfaceContainerLow = Color(0xFF171D21),
) else lightColorScheme(
    primary = Color(0xFF1F5A7A), onPrimary = Color.White, primaryContainer = Color(0xFFCDE8F7), onPrimaryContainer = Color(0xFF08364D),
    secondaryContainer = Color(0xFFDCE7EE), onSecondaryContainer = Color(0xFF22333D),
    background = Color(0xFFF4F7F9), surface = Color(0xFFF4F7F9), surfaceContainer = Color.White, surfaceContainerHigh = Color(0xFFE9EFF3),
    surfaceContainerHighest = Color(0xFFDFE7EC), surfaceContainerLow = Color.White,
)

fun palette(site: Color, dark: Boolean): ColorScheme {
    val mix = { to: Color, part: Float -> lerp(site, to, part) }
    return if (dark) darkColorScheme(
        primary = site.until(Color(0xFF242D33), Color.White, 6f), onPrimary = mix(Color.Black, .75f), primaryContainer = mix(Night, .5f), onPrimaryContainer = mix(Color.White, .85f),
        secondaryContainer = mix(Night, .65f), onSecondaryContainer = mix(Color.White, .85f),
        background = mix(Night, .97f), surface = mix(Night, .97f), surfaceContainer = mix(Color(0xFF1D2327), .95f), surfaceContainerHigh = mix(Color(0xFF272E32), .95f),
        surfaceContainerHighest = mix(Color(0xFF333A3E), .95f), surfaceContainerLow = mix(Color(0xFF191F22), .95f), outlineVariant = mix(Color(0xFF333B40), .92f),
    ) else lightColorScheme(
        primary = site.until(Color.White, Color.Black, 5f), onPrimary = Color.White, primaryContainer = mix(Color.White, .78f), onPrimaryContainer = mix(Color.Black, .7f),
        secondaryContainer = mix(Color.White, .82f), onSecondaryContainer = mix(Color.Black, .7f),
        background = mix(Color(0xFFF5F6F7), .95f), surface = mix(Color(0xFFF5F6F7), .95f), surfaceContainer = Color.White, surfaceContainerHigh = Color.White,
        surfaceContainerHighest = mix(Color(0xFFE4E7E9), .93f), surfaceContainerLow = Color.White, outlineVariant = mix(Color(0xFFE2E5E7), .93f),
    )
}

val LocalHeader = staticCompositionLocalOf { Header(Own, false) }
val LocalDark = staticCompositionLocalOf { false }

@Composable
fun Theme(content: @Composable () -> Unit) {
    val app = LocalApp.current
    val dark = when (app.look) { "light" -> false; "dark" -> true; else -> isSystemInDarkTheme() }
    val site = app.siteColor?.let { Color(it) } ?: Own
    val legacy = app.legacy
    val colors = remember(site, dark, legacy) { if (legacy) legacyPalette(dark) else palette(site, dark) }
    val header = remember(site, dark, legacy) { Header(site, dark, colors.takeIf { legacy }) }
    LaunchedEffect(header, colors) { app.colorBars(header.text.luminance() > .5f, dark, colors.background.toArgb()) }
    val font = FontFamily(Font(R.font.vazirmatn_regular), Font(R.font.vazirmatn_medium, FontWeight.Medium), Font(R.font.vazirmatn_bold, FontWeight.Bold))
    val t = Typography()
    MaterialTheme(colors, typography = Typography(
        headlineSmall = t.headlineSmall.copy(fontFamily = font, fontWeight = FontWeight.Bold), titleLarge = t.titleLarge.copy(fontFamily = font, fontWeight = FontWeight.Bold),
        titleMedium = t.titleMedium.copy(fontFamily = font, fontWeight = if (legacy) FontWeight.Medium else FontWeight.Bold), titleSmall = t.titleSmall.copy(fontFamily = font),
        bodyLarge = t.bodyLarge.copy(fontFamily = font), bodyMedium = t.bodyMedium.copy(fontFamily = font), bodySmall = t.bodySmall.copy(fontFamily = font),
        labelLarge = t.labelLarge.copy(fontFamily = font), labelMedium = t.labelMedium.copy(fontFamily = font), labelSmall = t.labelSmall.copy(fontFamily = font),
    )) { CompositionLocalProvider(LocalHeader provides header, LocalDark provides dark, content = content) }
}

/**
 * Continues the top bar downwards, with the bars of the app icon faintly at its end. It has to stand still:
 * scrolled under the top bar it would show an edge. [plain] is for a screen where it does scroll. Without [stripes] there are no bars, for a header full of text.
 */
@Composable
fun Hero(plain: Boolean = false, stripes: Boolean = !plain, content: @Composable ColumnScope.() -> Unit) = CompositionLocalProvider(LocalContentColor provides LocalHeader.current.text) {
    val header = LocalHeader.current
    if (LocalApp.current.legacy) return@CompositionLocalProvider Column(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp), Arrangement.spacedBy(12.dp), content = content)
    Column(Modifier.fillMaxWidth().clip(RoundedCornerShape(bottomStart = 28.dp, bottomEnd = 28.dp)).background(Brush.verticalGradient(listOf(header.top, if (plain) header.top else header.bottom))).drawBehind {
        if (!stripes) return@drawBehind
        val unit = 5.dp.toPx()
        var x = size.width - (bars.sum() + 2.5f * bars.size) * unit
        bars.forEach { w ->
            val left = if (layoutDirection == LayoutDirection.Rtl) size.width - x - w * unit else x
            drawRect(Brush.verticalGradient(listOf(Color.Transparent, header.text.copy(alpha = .08f))), Offset(left, 0f), Size(w * unit, size.height))
            x += (w + 2.5f) * unit
        }
    }.padding(start = 16.dp, end = 16.dp, top = 4.dp, bottom = 20.dp), Arrangement.spacedBy(12.dp), content = content)
}

/** The app icon with its scan line moving. It stops after a few seconds: a screen that keeps drawing empties the battery. */
@Composable
fun ScanFrame(size: Dp) {
    if (LocalApp.current.legacy) return Icon(Icons.Default.QrCodeScanner, null, Modifier.size(size))
    val line = remember { Animatable(0f) }
    LaunchedEffect(Unit) { repeat(3) { line.animateTo(1f, tween(900)); line.animateTo(0f, tween(900)) }; line.animateTo(.5f, tween(450)) }
    val header = LocalHeader.current
    Canvas(Modifier.size(size)) {
        val s = this.size.width
        val pen = s * .06f
        val arm = s * .24f
        for (x in listOf(0f, s)) for (y in listOf(0f, s)) {
            drawLine(header.text, Offset(x, y), Offset(if (x == 0f) arm else s - arm, y), pen, StrokeCap.Round)
            drawLine(header.text, Offset(x, y), Offset(x, if (y == 0f) arm else s - arm), pen, StrokeCap.Round)
        }
        val unit = s * .64f / (bars.sum() + 2.5f * (bars.size - 1))
        var x = s * .18f
        bars.forEach { w -> drawRect(header.text, Offset(x, s * .22f), Size(w * unit, s * .56f)); x += (w + 2.5f) * unit }
        drawRoundRect(header.line, Offset(s * .08f, s * (.2f + .6f * line.value) - pen / 2), Size(s * .84f, pen), CornerRadius(pen))
    }
}

/** A colour for text and icons on the current background. */
@Composable
fun Color.readable() = if (LocalDark.current) lerp(this, Color.White, .55f) else this

/** The same colour, soft enough to stand behind [readable] text. */
@Composable
fun Color.soft() = if (LocalDark.current) lerp(this, Color(0xFF1A2227), .65f) else lerp(this, Color.White, .87f)

@Composable
fun IconBadge(icon: ImageVector, color: Color, size: Dp = 44.dp) =
    if (LocalApp.current.legacy) Icon(icon, null, Modifier.size(size * .73f), tint = MaterialTheme.colorScheme.primary)
    else Box(Modifier.size(size).clip(RoundedCornerShape(size * .32f)).background(color.soft()), Alignment.Center) { Icon(icon, null, Modifier.size(size * .55f), tint = color.readable()) }

/** A card. With [onClick] it can be tapped. */
@Composable
fun Panel(modifier: Modifier = Modifier, onClick: (() -> Unit)? = null, content: @Composable () -> Unit) {
    val color = MaterialTheme.colorScheme.surfaceContainer
    val border = if (LocalApp.current.legacy) null else BorderStroke(1.dp, MaterialTheme.colorScheme.outlineVariant)
    if (onClick == null) Surface(modifier, Rounded, color, border = border, content = content) else Surface(onClick, modifier, shape = Rounded, color = color, border = border, content = content)
}

/** One line of a long list: a card, or in the legacy look plain with a line under it. */
@Composable
fun ListRow(onClick: () -> Unit, content: @Composable () -> Unit) =
    if (LocalApp.current.legacy) Column(Modifier.fillMaxWidth().clickable(onClick = onClick).padding(horizontal = 4.dp)) { content(); HorizontalDivider(Modifier.padding(horizontal = 12.dp)) }
    else Panel(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp), onClick, content)

@Composable
fun Heading(text: String) = Text(text, Modifier.padding(top = 4.dp), style = MaterialTheme.typography.titleSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)

/** Slides in once, when the screen opens. Follows the device's "remove animations" setting. */
@Composable
fun Modifier.arrive(): Modifier {
    if (LocalApp.current.legacy) return this
    val shown = remember { Animatable(0f) }
    LaunchedEffect(Unit) { shown.animateTo(1f, tween(260)) }
    return graphicsLayer { alpha = shown.value; translationY = (1 - shown.value) * 24.dp.toPx() }
}
