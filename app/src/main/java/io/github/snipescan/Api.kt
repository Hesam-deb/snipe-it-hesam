package io.github.snipescan

import androidx.core.text.HtmlCompat
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONArray
import org.json.JSONObject
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URI
import java.net.URL
import java.net.URLEncoder
import java.time.LocalDate

/** What went wrong, in a form the screens can translate. [text] is the server's own message. */
class ApiError(val kind: Kind, val text: String = "") : Exception(text.ifEmpty { kind.name }) {
    enum class Kind { NETWORK, NOT_SNIPE, SIGNED_OUT, FORBIDDEN, BUSY, NOT_FOUND, SERVER, OTHER_SERVER, LINK, WRONG_LOGIN, NEEDS_CODE, WRONG_CODE, ENROLL, NO_API, NO_FORM }
}

/** Snipe-IT escapes its texts for web pages, so &amp; and the like are turned back here. */
fun plain(text: String): String =
    if ('&' in text || '<' in text) HtmlCompat.fromHtml(text, HtmlCompat.FROM_HTML_MODE_COMPACT).toString().trim() else text

fun JSONObject.str(key: String): String = if (isNull(key)) "" else plain(optString(key))
fun JSONObject.obj(key: String): JSONObject? = optJSONObject(key)
fun JSONArray?.objects(): List<JSONObject> = if (this == null) emptyList() else (0 until length()).mapNotNull { optJSONObject(it) }

/** "messages" is a text, or a list of texts per field. */
fun messageOf(json: JSONObject): String = when (val m = json.opt("messages")) {
    is JSONObject -> m.keys().asSequence().map { key ->
        when (val v = m.get(key)) {
            is JSONArray -> (0 until v.length()).joinToString("\n") { plain(v.getString(it)) }
            else -> plain(v.toString())
        }
    }.joinToString("\n")
    null, JSONObject.NULL -> ""
    else -> plain(m.toString())
}

data class Option(val id: Int, val name: String)

/** A custom field of an asset: its label, its column in the API and its text. */
data class Custom(val name: String, val column: String, val value: String)

data class Asset(
    val id: Int, val tag: String, val name: String, val serial: String,
    val model: Option?, val modelNumber: String, val category: String, val manufacturer: String,
    val status: Option?, val statusMeta: String, val statusType: String,
    val holder: Option?, val holderType: String,
    val location: String, val home: Option?, val notes: String,
    val canCheckout: Boolean, val canCheckin: Boolean, val canAudit: Boolean, val canEdit: Boolean,
    val company: Option?, val supplier: Option?, val order: String, val cost: String, val warranty: String,
    val requestable: Boolean, val byod: Boolean, val image: String,
    val dates: Map<String, String>, val isoDates: Map<String, String>, val custom: List<Custom>,
) {
    /** Snipe-IT keeps the label "Ready to Deploy" on an asset somebody has. A label that says more, such as "Needs repair", still counts. */
    val isDeployed get() = (holder != null || statusMeta == "deployed") && statusType in listOf("", "deployable")
    val title get() = name.ifEmpty { listOf(model?.name.orEmpty(), modelNumber).filter { it.isNotEmpty() }.joinToString(" ") }
}

private fun JSONObject.option(key: String) = obj(key)?.let { Option(it.optInt("id"), it.str("name")) }

fun assetOf(j: JSONObject): Asset {
    val actions = j.obj("available_actions") ?: JSONObject()
    val holder = j.option("assigned_to")
    val custom = j.obj("custom_fields")?.let { all -> all.keys().asSequence().map { Custom(plain(it), all.obj(it)?.str("field").orEmpty(), all.obj(it)?.str("value").orEmpty()) }.toList() }
    return Asset(
        id = j.getInt("id"), tag = j.str("asset_tag"), name = j.str("name"), serial = j.str("serial"),
        model = j.option("model"), modelNumber = j.str("model_number"),
        category = j.obj("category")?.str("name").orEmpty(), manufacturer = j.obj("manufacturer")?.str("name").orEmpty(),
        status = j.option("status_label"), statusMeta = j.obj("status_label")?.str("status_meta").orEmpty(), statusType = j.obj("status_label")?.str("status_type").orEmpty(),
        holder = holder, holderType = j.obj("assigned_to")?.str("type").orEmpty(),
        location = j.obj("location")?.str("name").orEmpty(), home = j.option("rtd_location"), notes = j.str("notes"),
        canCheckout = holder == null && j.optBoolean("user_can_checkout") && actions.optBoolean("checkout"),
        canCheckin = holder != null && actions.optBoolean("checkin"),
        canAudit = actions.optBoolean("audit") && j.isNull("deleted_at"), canEdit = actions.optBoolean("update"),
        company = j.option("company"), supplier = j.option("supplier"), order = j.str("order_number"), cost = j.str("purchase_cost"),
        warranty = Regex("\\d+").find(latinDigits(j.str("warranty_months")))?.value.orEmpty(),
        requestable = j.optBoolean("requestable"), byod = j.optBoolean("byod"), image = j.str("image"),
        dates = listOf("last_checkout", "expected_checkin", "last_audit_date", "next_audit_date", "purchase_date", "warranty_expires", "asset_eol_date").associateWith { j.date(it) },
        isoDates = listOf("purchase_date", "next_audit_date").associateWith { key -> j.obj(key)?.let { it.str("date").ifEmpty { it.str("datetime").take(10) } }.orEmpty() },
        custom = custom.orEmpty(),
    )
}

/** One field of a history entry. [field] is a column such as purchase_date, or already a name in the site's language. */
data class Change(val field: String, val old: String, val new: String)

fun changesIn(entry: JSONObject): List<Change> = entry.obj("log_meta")?.let { all ->
    fun JSONObject.side(key: String) = str(key).replace(Regex("^\\[id: \\d+] "), "")
    all.keys().asSequence().map { key -> all.obj(key)?.let { Change(plain(key), it.side("old"), it.side("new")) } ?: Change(plain(key), "", all.str(key)) }.filter { it.old != it.new }.toList()
}.orEmpty()

/** What a scanned code points at. */
sealed interface Code {
    data class Id(val id: Int) : Code
    data class Tag(val tag: String) : Code
    data class Text(val text: String) : Code
    data class Item(val kind: Stock, val id: Int) : Code
    data class Elsewhere(val host: String) : Code
    data class Serial(val serial: String) : Code
    data class Link(val host: String) : Code
}

/**
 * Labels hold the asset's address or its tag. An address of another server is not followed: its ID
 * belongs to some other asset here. A plain number is never taken as an ID, for the same reason.
 */
fun readCode(raw: String, server: String): Code {
    val code = latinDigits(raw.trim())
    if (!code.startsWith("http://", true) && !code.startsWith("https://", true)) return Code.Text(code)
    val uri = runCatching { URI(code) }.getOrNull() ?: return Code.Text(code)
    val path = uri.path.orEmpty()
    if (!uri.authority.equals(URI(server).authority, true)) return when {
        Regex("/(hardware|ht|${Stock.entries.joinToString("|") { it.path }})/[^/]+/?$").containsMatchIn(path) -> Code.Elsewhere(uri.authority.orEmpty())
        else -> serialIn(uri)?.let { Code.Serial(it) } ?: Code.Link(uri.authority.orEmpty())
    }
    Regex("/hardware/(\\d+)(?:/|$)").find(path)?.let { return Code.Id(it.groupValues[1].toInt()) }
    Regex("/ht/([^/]+)").find(path)?.let { return Code.Tag(it.groupValues[1]) }
    Stock.entries.forEach { kind -> Regex("/${kind.path}/(\\d+)(?:/|$)").find(path)?.let { return Code.Item(kind, it.groupValues[1].toInt()) } }
    return Code.Text(code)
}

/** Makers print support links that hold the serial: https://qs.asus.com/X1N0CV000000001 or …?sn=ABC1234. */
private fun serialIn(uri: URI): String? {
    val named = uri.query.orEmpty().split('&').firstOrNull { it.substringBefore('=').lowercase() in setOf("sn", "serial", "serialnumber", "serial_number") }?.substringAfter('=')
    return (named ?: uri.path.orEmpty().trimEnd('/').substringAfterLast('/')).takeIf { s -> Regex("[A-Z0-9-]{6,40}").matches(s) && s.count { it.isDigit() } >= 3 }
}

/** The header colour from the page's style, new Snipe-IT first, then older ones. shortcut: #rgb, #rrggbb and rgb() only, add names and hsl() if a site uses them. */
fun siteColorIn(page: String): Int? {
    val css = (Regex("--main-theme-color:\\s*([^;}]+)").find(page) ?: Regex("\\.main-header[^{}]*\\{\\s*background-color:\\s*([^;}]+)").find(page))?.groupValues?.get(1)?.trim() ?: return null
    val hex = Regex("#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})").matchEntire(css)?.groupValues?.get(1)?.let { h -> if (h.length == 3) h.map { "$it$it" }.joinToString("") else h }
        ?: Regex("rgba?\\((\\d{1,3})\\D+(\\d{1,3})\\D+(\\d{1,3}).*").matchEntire(css)?.destructured?.toList()?.joinToString("") { "%02x".format(it.toInt().coerceAtMost(255)) }
    return hex?.let { (0xFF000000 or it.toLong(16)).toInt() }
}

fun siteNameIn(page: String) = Regex("<title>(.*?)</title>", RegexOption.DOT_MATCHES_ALL).find(page)?.groupValues?.get(1)?.trim()?.ifEmpty { null }

/** Reads 2026-12-29 as it is and 1405/10/08 as Jalali. Returns what the API wants, or null if it is no date. */
fun isoDate(text: String): String? {
    val (y, m, d) = Regex("(\\d{4})[-/.](\\d{1,2})[-/.](\\d{1,2})").matchEntire(latinDigits(text.trim()))?.destructured?.toList()?.map { it.toInt() } ?: return null
    if (y >= 1700) return runCatching { LocalDate.of(y, m, d).toString() }.getOrNull()
    if (m !in 1..12 || d !in 1..(if (m <= 6) 31 else 30)) return null
    val jy = y + 1595
    var days = -355668 + 365 * jy + jy / 33 * 8 + (jy % 33 + 3) / 4 + d + if (m < 7) (m - 1) * 31 else (m - 7) * 30 + 186
    var gy = 400 * (days / 146097)
    days %= 146097
    if (days > 36524) { days--; gy += 100 * (days / 36524); days %= 36524; if (days >= 365) days++ }
    gy += 4 * (days / 1461)
    days %= 1461
    if (days > 365) { gy += (days - 1) / 365; days = (days - 1) % 365 }
    return LocalDate.ofYearDay(gy, days + 1).toString()
}

/**
 * Tells a new asset tag from a new serial by the ones this server already has: 000123 and 000999 have the
 * same shape, a serial rarely shares it. Learned from the data, because every company numbers differently.
 */
class CodeShapes(assets: List<Pair<String, String>>) {
    private val tags = assets.map { shape(it.first) }.filter { it.isNotEmpty() }.groupingBy { it }.eachCount()
    // Some assets have their tag typed in as the serial too; those say nothing about serials.
    private val serials = assets.filter { it.first != it.second }.map { shape(it.second) }.filter { it.isNotEmpty() }.groupingBy { it }.eachCount()

    /** True for a tag, false for a serial, null if it cannot be told. */
    fun isTag(code: String): Boolean? {
        val asTag = tags[shape(code)] ?: 0
        val asSerial = serials[shape(code)] ?: 0
        return when {
            tags.isEmpty() -> null
            asTag > asSerial -> true
            // Tags follow a pattern, so a code of an unseen shape is most likely a serial.
            asTag < asSerial || asTag == 0 -> false
            else -> null
        }
    }

    /** Letters stay, digits become 9; a leading zero stays, since it sets many tags apart from serials. */
    private fun shape(code: String) = latinDigits(code.trim()).uppercase().mapIndexed { i, c -> if (c in '1'..'9' || c == '0' && i > 0) '9' else c }.joinToString("")
}

fun latinDigits(text: String) = text.map { c ->
    when (c) { in '۰'..'۹' -> '0' + (c - '۰'); in '٠'..'٩' -> '0' + (c - '٠'); else -> c }
}.joinToString("")

fun enc(value: String): String = URLEncoder.encode(value, "UTF-8").replace("+", "%20")

private class Reply(val code: Int, val type: String, val body: ByteArray, val location: String, val cookies: List<String>) {
    val text get() = String(body)
}

private suspend fun request(method: String, url: String, headers: Map<String, String>, body: ByteArray? = null): Reply = withContext(Dispatchers.IO) {
    try {
        val c = URL(url).openConnection() as HttpURLConnection
        try {
            c.requestMethod = method
            c.connectTimeout = 10_000
            c.readTimeout = 30_000
            c.instanceFollowRedirects = false
            headers.forEach { (k, v) -> c.setRequestProperty(k, v) }
            if (body != null) {
                c.doOutput = true
                c.outputStream.use { it.write(body) }
            }
            val code = c.responseCode
            val bytes = (if (code >= 400) c.errorStream else c.inputStream)?.use { it.readBytes() } ?: ByteArray(0)
            Reply(code, c.contentType.orEmpty(), bytes, c.getHeaderField("Location").orEmpty(),
                c.headerFields.entries.filter { it.key.equals("Set-Cookie", true) }.flatMap { it.value })
        } finally {
            c.disconnect()
        }
    } catch (e: IOException) {
        throw ApiError(ApiError.Kind.NETWORK, e.message.orEmpty())
    }
}

class Api(val server: String, val token: String) {
    private val headers = mapOf("Authorization" to "Bearer $token", "Accept" to "application/json")

    private suspend fun call(method: String, path: String, body: JSONObject?): Reply {
        val h = if (body == null) headers else headers + ("Content-Type" to "application/json")
        val r = request(method, "$server/api/v1/$path", h, body?.toString()?.toByteArray())
        when (r.code) {
            in 200..299, 422 -> return r
            401 -> throw ApiError(ApiError.Kind.SIGNED_OUT)
            403 -> throw ApiError(ApiError.Kind.FORBIDDEN)
            404 -> throw ApiError(ApiError.Kind.NOT_FOUND)
            429 -> throw ApiError(ApiError.Kind.BUSY)
            in 300..399 -> throw ApiError(ApiError.Kind.NOT_SNIPE)
            else -> throw ApiError(ApiError.Kind.SERVER, "HTTP ${r.code}")
        }
    }

    /** Snipe-IT reports most errors with HTTP 200 and "status": "error". */
    private fun json(r: Reply): JSONObject {
        val j = runCatching { JSONObject(r.text) }.getOrElse { throw ApiError(ApiError.Kind.NOT_SNIPE) }
        if (j.optString("status") == "error") throw ApiError(ApiError.Kind.SERVER, messageOf(j))
        if (r.code == 422) throw ApiError(ApiError.Kind.SERVER, messageOf(JSONObject().put("messages", j.opt("errors") ?: j.opt("message"))))
        return j
    }

    suspend fun get(path: String) = json(call("GET", path, null))
    suspend fun send(method: String, path: String, body: JSONObject = JSONObject()) = json(call(method, path, body))

    suspend fun pdf(path: String): ByteArray {
        val r = call("POST", path, JSONObject())
        if (!r.type.startsWith("application/pdf")) json(r)
        return r.body
    }

    /** Holds the site's name and colour. The API tells those to administrators only, this page to everyone. Null if it cannot be read. */
    suspend fun signInPage(): String? = try { request("GET", "$server/login", emptyMap()).takeIf { it.code == 200 }?.text } catch (e: ApiError) { null }

    /** A picture of this server. The token is not sent: pictures are public files. */
    suspend fun picture(url: String): ByteArray? =
        if (!url.startsWith("$server/")) null else request("GET", url, emptyMap()).takeIf { it.code == 200 && it.type.startsWith("image/") }?.body

    suspend fun asset(id: Int) = assetOf(get("hardware/$id"))

    /** The assets a scan can mean: one, none, or several that share a serial. */
    suspend fun find(raw: String): List<Asset> = when (val code = readCode(raw, server)) {
        is Code.Elsewhere -> throw ApiError(ApiError.Kind.OTHER_SERVER, code.host)
        is Code.Link -> throw ApiError(ApiError.Kind.LINK, code.host)
        is Code.Serial -> bySerial(code.serial)
        is Code.Id -> listOf(asset(code.id))
        is Code.Tag -> byTag(code.tag)
        is Code.Item -> emptyList()
        is Code.Text -> byTag(code.text).ifEmpty { bySerial(code.text) }
    }

    private suspend fun byTag(tag: String) = lookup("hardware/bytag/${enc(tag)}")
    suspend fun bySerial(serial: String) = lookup("hardware/byserial/${enc(serial)}")

    private suspend fun lookup(path: String): List<Asset> {
        val j = try {
            json(call("GET", path, null))
        } catch (e: ApiError) {
            if (e.kind == ApiError.Kind.NOT_FOUND || e.kind == ApiError.Kind.SERVER && !e.text.startsWith("HTTP")) return emptyList()
            throw e
        }
        return if (j.has("rows")) j.optJSONArray("rows").objects().map(::assetOf) else listOf(assetOf(j))
    }
}

/**
 * Signs in the way the website does: its login form, its two-factor page and then its API key page.
 * So LDAP accounts, two-factor codes and login limits work as they do there, on any Snipe-IT.
 */
class WebLogin(var server: String) {
    private val cookies = mutableMapOf<String, String>()
    private var csrf = ""

    private suspend fun page(path: String, form: Map<String, String>? = null): Reply {
        val h = mutableMapOf("Cookie" to cookies.entries.joinToString("; ") { "${it.key}=${it.value}" }, "Referer" to "$server/login")
        if (form != null) h["Content-Type"] = "application/x-www-form-urlencoded"
        val body = form?.entries?.joinToString("&") { "${it.key}=${enc(it.value)}" }?.toByteArray()
        val r = request(if (form == null) "GET" else "POST", server + path, h, body)
        r.cookies.forEach { val pair = it.substringBefore(';'); cookies[pair.substringBefore('=')] = pair.substringAfter('=') }
        Regex("name=\"_token\" value=\"([^\"]+)\"|name=\"csrf-token\" content=\"([^\"]+)\"").find(r.text)?.let { csrf = it.groupValues[1] + it.groupValues[2] }
        if (r.code == 429) throw ApiError(ApiError.Kind.BUSY)
        if (r.code >= 500) throw ApiError(ApiError.Kind.SERVER, "HTTP ${r.code}")
        return r
    }

    private fun Reply.path() = runCatching { URI(location).path.orEmpty() }.getOrDefault("")

    suspend fun start(username: String, password: String, device: String): String {
        var first = page("/login")
        if (first.code in 300..399) {
            // Only from http to https on the same host: a password never follows any other redirect.
            val to = runCatching { URI(first.location) }.getOrNull()
            if (to?.scheme != "https" || to.host != URI(server).host) throw ApiError(ApiError.Kind.NOT_SNIPE)
            server = "https://${to.authority}${URI(server).path}"
            first = page("/login")
        }
        if (first.code == 403) throw ApiError(ApiError.Kind.NO_FORM)
        if (csrf.isEmpty()) throw ApiError(ApiError.Kind.NOT_SNIPE)
        if ("name=\"password\"" !in first.text) throw ApiError(ApiError.Kind.NO_FORM)
        val r = page("/login", mapOf("_token" to csrf, "username" to username, "password" to password))
        if (r.code == 403 || r.code == 200) throw ApiError(ApiError.Kind.NO_FORM)
        if (r.path().endsWith("/login")) throw ApiError(ApiError.Kind.WRONG_LOGIN)
        return token(device)
    }

    suspend fun code(code: String, device: String): String {
        page("/two-factor")
        val r = page("/two-factor", mapOf("_token" to csrf, "two_factor_secret" to latinDigits(code.trim())))
        if (r.path().endsWith("/two-factor")) throw ApiError(ApiError.Kind.WRONG_CODE)
        return token(device)
    }

    private suspend fun token(device: String): String {
        val r = page("/account/api")
        when {
            r.path().endsWith("/two-factor-enroll") -> throw ApiError(ApiError.Kind.ENROLL)
            r.path().endsWith("/two-factor") -> throw ApiError(ApiError.Kind.NEEDS_CODE)
            r.path().endsWith("/login") -> throw ApiError(ApiError.Kind.WRONG_LOGIN)
            r.code != 200 -> throw ApiError(ApiError.Kind.NO_API)
        }
        val made = request("POST", "$server/api/v1/account/personal-access-tokens", mapOf(
            "Cookie" to cookies.entries.joinToString("; ") { "${it.key}=${it.value}" }, "X-CSRF-TOKEN" to csrf,
            "Accept" to "application/json", "Content-Type" to "application/x-www-form-urlencoded",
        ), "name=${enc("Snipe Scan ($device)")}".toByteArray())
        return runCatching { JSONObject(made.text).getJSONObject("payload").getString("token") }.getOrElse { throw ApiError(ApiError.Kind.NO_API) }
    }
}
