package io.github.snipescan

import android.app.LocaleManager
import android.content.Context
import android.content.Intent
import android.media.AudioManager
import android.media.ToneGenerator
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.LocaleList
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.setContent
import androidx.activity.SystemBarStyle
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveableStateHolder
import androidx.core.content.FileProvider
import com.journeyapps.barcodescanner.ScanContract
import com.journeyapps.barcodescanner.ScanOptions
import org.json.JSONArray
import org.json.JSONObject
import java.io.File

enum class Mode(val title: Int) { CHECKOUT(R.string.checkout), CHECKIN(R.string.checkin), AUDIT(R.string.audit) }

/** Makes the form fill in many assets at once: new ones if [adding], else only what is changed. [model] decides the custom fields. */
class Shared(val adding: Boolean, val start: Template?, val model: Option?, val onDone: (Template) -> Unit)

sealed class Screen {
    data object Home : Screen()
    /** Keeps what was ticked while another screen is open. */
    class Assets(val filter: String = "") : Screen() {
        val chosen = mutableStateListOf<Asset>()
        var choosing by mutableStateOf(false)
    }
    data class Detail(val id: Int) : Screen()
    data class Checkout(val asset: Asset) : Screen()
    data class Checkin(val asset: Asset) : Screen()
    data class Audit(val asset: Asset) : Screen()
    data class Handover(val asset: Asset) : Screen()
    /** [codes] were read from a photo and can be tapped into the fields. */
    class Edit(val asset: Asset? = null, val tag: String = "", val serial: String = "", val codes: List<String> = emptyList(), val onAdded: ((Asset) -> Unit)? = null, val shared: Shared? = null) : Screen()
    /** [ready] are assets found in photos, waiting for one tap to save them all. */
    class Batch(val mode: Mode, val person: Option? = null, val ready: List<Asset> = emptyList()) : Screen()
    /** [into] is the list that wants what is found. Keeps what was read, so that opening an asset and coming back does not read all photos again. */
    class Photos(uris: List<Uri>, val mode: Mode? = null, val person: Option? = null, val into: Screen? = null) : Screen() {
        val photos = uris.map(::Photo)
        val unticked = mutableStateListOf<Int>()
    }
    class AddMany(rows: List<NewRow>, start: Template?) : Screen() {
        val rows = rows.toMutableStateList()
        var template by mutableStateOf(start)
        val problems = mutableStateMapOf<NewRow, String>()
    }
    class EditMany(assets: List<Asset> = emptyList()) : Screen() {
        val assets = assets.toMutableStateList()
        var template by mutableStateOf<Template?>(null)
    }
    data object People : Screen()
    data class Person(val person: Option) : Screen()
    data class StockList(val kind: Stock) : Screen()
    data class StockItem(val kind: Stock, val id: Int) : Screen()
    data class StockCheckout(val kind: Stock, val id: Int, val name: String, val remaining: Int) : Screen()
    data object Activity : Screen()
    data object Settings : Screen()
}

/** Everything the screens share: who is signed in, where we are, and who gets the next scan. */
class App(private val activity: MainActivity) {
    private val prefs = activity.getSharedPreferences("app", Context.MODE_PRIVATE)
    var api by mutableStateOf(prefs.getString("token", null)?.let { Api(prefs.getString("server", "")!!, it) })
        private set
    var userName by mutableStateOf(prefs.getString("user", "")!!)
        private set
    /** Empty until the server has told it. */
    var siteName by mutableStateOf(prefs.getString("site", "")!!)
        private set
    /** The colour of the site's own header. Null until known, or if it cannot be read. */
    var siteColor by mutableStateOf(if (prefs.contains("color")) prefs.getInt("color", 0) else null)
        private set
    private var siteKnown = false
    /** Once per start is enough: a site rarely changes its name or colour. */
    suspend fun learnSite() {
        if (siteKnown) return
        val page = api?.signInPage() ?: return
        siteKnown = true
        siteName = siteNameIn(page)?.let(::plain).orEmpty()
        siteColor = siteColorIn(page)
        prefs.edit().putString("site", siteName).apply { siteColor?.let { putInt("color", it) } ?: remove("color") }.apply()
    }

    /** "light", "dark" or, empty, whatever the device uses. */
    var look by mutableStateOf(prefs.getString("look", "")!!)
        private set
    /** The look of the first versions, with everything the new one can do. */
    var legacy by mutableStateOf(prefs.getBoolean("legacy", false))
        private set
    fun chooseLegacy(on: Boolean) { legacy = on; prefs.edit().putBoolean("legacy", on).apply() }

    init { dateStyle = Dates.entries.find { it.name == prefs.getString("dates", null) } ?: Dates.SITE }
    fun chooseDates(style: Dates) { dateStyle = style; prefs.edit().putString("dates", style.name).apply(); changes++ }

    fun chooseLook(key: String) { look = key; prefs.edit().putString("look", key).apply() }
    fun colorBars(whiteOnTop: Boolean, dark: Boolean, background: Int) = activity.enableEdgeToEdge(
        if (whiteOnTop) SystemBarStyle.dark(0) else SystemBarStyle.light(0, 0),
        if (dark) SystemBarStyle.dark(background) else SystemBarStyle.light(background, background),
    )
    /** The batch of new assets being scanned, kept on the device until it is saved. */
    fun keepDraft(rows: List<NewRow>, template: Template?) {
        val list = JSONArray().apply { rows.forEach { put(JSONArray().put(it.tag).put(it.serial).put(it.closed)) } }
        prefs.edit().putString("draft", JSONObject().put("server", api?.server ?: return).put("rows", list).put("template", template?.toJson()).toString()).apply()
    }
    fun addMany(): Screen.AddMany {
        val j = prefs.getString("draft", null)?.let { runCatching { JSONObject(it) }.getOrNull() }
        val list = j?.optJSONArray("rows") ?: JSONArray()
        val rows = (0 until list.length()).map { i -> list.getJSONArray(i).let { NewRow(it.getString(0), it.getString(1), it.getBoolean(2)) } }
        // The numbers of models and places mean something else on another server.
        return Screen.AddMany(rows, j?.takeIf { it.optString("server") == api?.server }?.obj("template")?.let { runCatching { templateOf(it) }.getOrNull() })
    }

    val lastServer get() = prefs.getString("server", "")!!

    val stack = mutableStateListOf<Pair<Int, Screen>>(0 to Screen.Home)
    private var nextKey = 1
    /** Goes up after every change, so lists and details behind the current screen load again. */
    var changes by mutableIntStateOf(0)
    var message by mutableStateOf<String?>(null)

    val hasScanner = activity.scanner.isPresent
    /** Chosen in the settings; at first what the device looks like. A phone scans with its camera only. */
    var isPhone by mutableStateOf(prefs.getBoolean("camera", !hasScanner))
        private set
    /** The innermost screen that wants scans is last. */
    val scanHandlers = mutableStateListOf<(String) -> Unit>()

    fun open(screen: Screen) { stack.add(nextKey++ to screen) }
    fun back() { if (stack.size > 1) stack.removeAt(stack.lastIndex) }
    fun replace(screen: Screen) { back(); open(screen) }
    fun home() { while (stack.size > 1) stack.removeAt(stack.lastIndex) }

    fun signIn(api: Api, user: String, locale: String) {
        prefs.edit().putString("server", api.server).putString("token", api.token).putString("user", user).apply()
        this.api = api
        userName = user
        // The first time, the app speaks the language the person uses in Snipe-IT.
        if (canSetLanguage && language.isEmpty() && locale.startsWith("fa")) language = "fa"
    }

    fun signOut() {
        prefs.edit().remove("token").remove("user").remove("site").remove("color").apply()
        File(activity.cacheDir, "documents").deleteRecursively()
        home()
        shapes = null
        siteName = ""
        siteColor = null
        siteKnown = false
        api = null
    }

    fun choosePhone(on: Boolean) {
        isPhone = on
        prefs.edit().putBoolean("camera", on).apply()
        activity.updateScanner()
    }

    private var shapes: CodeShapes? = null

    /** Reads the newest assets once, to learn what tags and serials look like here. Without it the app just asks. */
    suspend fun learn() {
        if (shapes == null) shapes = try {
            CodeShapes(api!!.get("hardware?limit=300&sort=id&order=desc").optJSONArray("rows").objects().map { it.str("asset_tag") to it.str("serial") })
        } catch (e: ApiError) { null }
    }

    /** The text of a code no asset has, and whether it is a tag (true), a serial (false) or unclear (null). Null for an address that is neither. */
    fun sort(code: String): Pair<String, Boolean?>? = when (val c = readCode(code, api!!.server)) {
        is Code.Tag -> c.tag to true
        is Code.Serial -> c.serial to false
        is Code.Text -> if (c.text.startsWith("http", true)) null else c.text to shapes?.isTag(c.text)
        else -> null
    }

    fun openCamera() = activity.openCamera()
    fun scanned(code: String) { scanHandlers.lastOrNull()?.invoke(code) }

    val canSetLanguage = Build.VERSION.SDK_INT >= 33
    var language: String
        get() = if (canSetLanguage) activity.getSystemService(LocaleManager::class.java).applicationLocales.toLanguageTags() else ""
        set(value) { if (canSetLanguage) activity.getSystemService(LocaleManager::class.java).applicationLocales = LocaleList.forLanguageTags(value) }

    fun errorTone() = runCatching {
        ToneGenerator(AudioManager.STREAM_NOTIFICATION, 90).let { it.startTone(ToneGenerator.TONE_PROP_NACK, 300); activity.window.decorView.postDelayed(it::release, 500) }
    }

    /** An empty file the camera app may write a photo to. */
    fun photoFile() = File(activity.cacheDir, "documents/photo.jpg").apply { parentFile!!.mkdirs() }.let { it to FileProvider.getUriForFile(activity, "${activity.packageName}.files", it) }

    fun saveDocument(name: String, bytes: ByteArray) =
        File(activity.cacheDir, "documents/$name.pdf").apply { parentFile!!.mkdirs(); writeBytes(bytes) }

    /** For printing or sending the document. */
    fun openElsewhere(file: File) {
        val uri = FileProvider.getUriForFile(activity, "${activity.packageName}.files", file)
        activity.startActivity(Intent(Intent.ACTION_VIEW).setDataAndType(uri, "application/pdf").addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION))
    }

    fun text(e: Throwable): String {
        val error = e as? ApiError ?: return e.message ?: e.toString()
        return when (error.kind) {
            ApiError.Kind.NETWORK -> activity.getString(R.string.e_network)
            ApiError.Kind.NOT_SNIPE -> activity.getString(R.string.e_not_snipe)
            ApiError.Kind.SIGNED_OUT -> activity.getString(R.string.e_signed_out)
            ApiError.Kind.FORBIDDEN -> activity.getString(R.string.e_forbidden)
            ApiError.Kind.BUSY -> activity.getString(R.string.e_busy)
            ApiError.Kind.NOT_FOUND -> activity.getString(R.string.e_not_found)
            ApiError.Kind.OTHER_SERVER -> activity.getString(R.string.e_other_server, error.text)
            ApiError.Kind.LINK -> activity.getString(R.string.e_link, error.text)
            ApiError.Kind.WRONG_LOGIN -> activity.getString(R.string.e_wrong_login)
            ApiError.Kind.NEEDS_CODE -> ""
            ApiError.Kind.WRONG_CODE -> activity.getString(R.string.e_wrong_code)
            ApiError.Kind.ENROLL -> activity.getString(R.string.e_enroll)
            ApiError.Kind.NO_API -> activity.getString(R.string.e_no_api)
            ApiError.Kind.NO_FORM -> activity.getString(R.string.e_no_form)
            ApiError.Kind.SERVER -> error.text.ifEmpty { activity.getString(R.string.e_server) }
        }
    }
}

val LocalApp = staticCompositionLocalOf<App> { error("no app") }

class MainActivity : ComponentActivity() {
    lateinit var scanner: PdaScanner
    private lateinit var app: App
    private var resumed = false
    private val camera = registerForActivityResult(ScanContract()) { result -> result.contents?.let { app.scanned(it.trim()) } }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        scanner = PdaScanner { app.scanned(it) }
        app = App(this)
        setContent { CompositionLocalProvider(LocalApp provides app) { Theme { Root() } } }
    }

    override fun onResume() { super.onResume(); resumed = true; updateScanner() }
    override fun onPause() { resumed = false; updateScanner(); super.onPause() }

    fun updateScanner() = if (resumed && !app.isPhone) scanner.start(this) else scanner.stop(this)

    // Asked here, because the camera screen calls a refused permission a broken camera.
    private val allowCamera = registerForActivityResult(ActivityResultContracts.RequestPermission()) { allowed ->
        if (allowed) camera.launch(ScanOptions().setPrompt("").setBeepEnabled(true).setOrientationLocked(false)) else app.message = getString(R.string.no_camera)
    }
    fun openCamera() = allowCamera.launch(android.Manifest.permission.CAMERA)
}

@Composable
private fun Root() {
    val app = LocalApp.current
    if (app.api == null) return Surface { LoginScreen() }
    BackHandler(app.stack.size > 1) { app.back() }
    val holder = rememberSaveableStateHolder()
    val (key, screen) = app.stack.last()
    holder.SaveableStateProvider(key) {
        when (screen) {
            Screen.Home -> HomeScreen()
            is Screen.Assets -> AssetsScreen(screen)
            is Screen.AddMany -> AddManyScreen(screen)
            is Screen.EditMany -> EditManyScreen(screen)
            is Screen.Detail -> DetailScreen(screen.id)
            is Screen.Checkout -> CheckoutScreen(screen.asset)
            is Screen.Checkin -> CheckinScreen(screen.asset)
            is Screen.Audit -> AuditScreen(screen.asset)
            is Screen.Handover -> HandoverScreen(screen.asset)
            is Screen.Edit -> EditScreen(screen)
            is Screen.Batch -> BatchScreen(screen.mode, screen.person, screen.ready)
            is Screen.Photos -> PhotosScreen(screen)
            Screen.People -> PeopleScreen()
            is Screen.Person -> PersonScreen(screen.person)
            is Screen.StockList -> StockScreen(screen.kind)
            is Screen.StockItem -> StockItemScreen(screen.kind, screen.id)
            is Screen.StockCheckout -> StockCheckoutScreen(screen.kind, screen.id, screen.name, screen.remaining)
            Screen.Activity -> ActivityScreen()
            Screen.Settings -> SettingsScreen()
        }
    }
}
