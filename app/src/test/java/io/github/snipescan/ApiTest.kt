package io.github.snipescan

import androidx.compose.ui.graphics.Color
import org.json.JSONObject
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class ApiTest {
    private val server = "http://10.0.0.5:3333"

    @Test fun `reads labels`() {
        assertEquals(Code.Id(12), readCode("$server/hardware/12", server))
        assertEquals(Code.Id(12), readCode(" $server/hardware/12/ ", server))
        assertEquals(Code.Tag("A 1"), readCode("$server/ht/A%201", server))
        assertEquals(Code.Text("001156"), readCode("۰۰۱۱۵۶", server))
        assertEquals(Code.Item(Stock.ACCESSORY, 4), readCode("$server/accessories/4", server))
        assertEquals(Code.Elsewhere("other:3333"), readCode("http://other:3333/hardware/12", server))
    }

    @Test fun `takes the serial out of a maker's link`() {
        assertEquals(Code.Serial("X1N0CV000000001"), readCode("https://qs.asus.com/X1N0CV000000001", server))
        assertEquals(Code.Serial("PF3ABC12"), readCode("https://support.example.com/qrcode?x=1&sn=PF3ABC12", server))
        listOf("https://example.com", "https://example.com/support", "https://example.com/a/index2024").forEach { assertEquals(Code.Link("example.com"), readCode(it, server)) }
        assertEquals(Code.Elsewhere("other:3333"), readCode("http://other:3333/ht/001234", server))
    }

    @Test fun `finds the site name`() {
        assertEquals("Shop", siteNameIn("<head>\n<title>\n Shop </title></head>"))
        assertEquals(null, siteNameIn("<title></title>"))
    }

    @Test fun `finds the site colour`() {
        assertEquals(0xFF3C8DBC.toInt(), siteColorIn(":root { --main-theme-color: #3c8dbc; }"))
        assertEquals(0xFFAABBCC.toInt(), siteColorIn(".main-header .navbar, .main-header .logo {\n background-color: #abc;"))
        assertEquals(0xFF0A141E.toInt(), siteColorIn("--main-theme-color: rgb(10, 20, 30);"))
        assertEquals(null, siteColorIn("--main-theme-color: tomato;"))
    }

    @Test fun `any site colour stays readable`() {
        for (c in listOf(0xFF3C8DBC, 0xFFFFD400, 0xFFFFFFFF, 0xFF000000, 0xFFE53935, 0xFF00C853, 0xFF1A237E, 0xFF808080)) for (dark in listOf(false, true)) {
            val site = Color(c); val h = Header(site, dark); val p = palette(site, dark); val name = "${c.toString(16)} dark=$dark"
            listOf(h.top, h.bottom, h.card).forEach { assertTrue("header $name", contrast(it, h.text) >= 4.4f) }
            assertTrue("button $name", contrast(p.primary, p.onPrimary) >= 4.4f)
            assertTrue("text $name", contrast(p.primary, p.surfaceContainer) >= 4.4f && contrast(p.primary, p.background) >= 4.4f)
            assertTrue("chosen $name", contrast(p.secondaryContainer, p.onSecondaryContainer) >= 4.4f)
        }
    }

    @Test fun `reads dates of both calendars`() {
        assertEquals("2026-12-29", isoDate("1405/10/08")); assertEquals("2026-03-20", isoDate("۱۴۰۴/۱۲/۲۹")); assertEquals("2025-03-20", isoDate("1403/12/30"))
        assertEquals("2026-03-21", isoDate("1405/1/1")); assertEquals("2026-01-05", isoDate("2026-1-5"))
        listOf("", "1405/13/01", "1405/07/31", "2026-02-30", "8/10/1405").forEach { assertEquals(null, isoDate(it)) }
    }

    @Test fun `turns every day into Jalali and back`() {
        assertEquals("1405/10/08", jalali("2026-12-29")); assertEquals("1403/12/30", jalali("2025-03-20")); assertEquals("1405/01/01", jalali("2026-03-21"))
        var day = java.time.LocalDate.of(1950, 1, 1)
        while (day.year < 2100) { assertEquals(day.toString(), isoDate(jalali(day.toString())!!)); day = day.plusDays(1) }
        listOf("", "2026-02-30", "0000-00-00", "text").forEach { assertEquals(null, jalali(it)) }
        assertEquals(30, daysOf(1403, 12).size); assertEquals(29, daysOf(1404, 12).size); assertEquals(31, daysOf(2026, 12).size)
    }

    @Test fun `writes dates as chosen`() {
        val j = JSONObject("""{"d":{"datetime":"2026-12-29 13:28:15","formatted":"site"},"e":null}""")
        try {
            val want = mapOf(Dates.SITE to "site", Dates.JALALI to "1405/10/08 13:28", Dates.GREGORIAN to "2026-12-29 13:28", Dates.BOTH to "1405/10/08 (2026-12-29) 13:28")
            want.forEach { (style, text) -> dateStyle = style; assertEquals(text, j.date("d")); assertEquals("", j.date("e")); assertEquals("A-1", shownDate("A-1")) }
            assertEquals("1405/10/08 (2026-12-29)", shownDate("2026-12-29 00:00:00"))
            dateStyle = Dates.SITE
            JSONObject("""{"d":{"date":"2026-12-29","formatted":"۱۴۰۵/۱۰/۰۸"}}""").date("d"); assertEquals("1405/10/08", typedDate("2026-12-29"))
            JSONObject("""{"d":{"date":"2026-12-29","formatted":"29 Dec 2026"}}""").date("d"); assertEquals("2026-12-29", typedDate("2026-12-29"))
        } finally { dateStyle = Dates.SITE; siteIsJalali = false }
    }

    @Test fun `reads what changed`() {
        val h = JSONObject("""{"log_meta":{"Status":{"old":"[id: 2] A B","new":"[id: 3] C"},"notes":{"old":"","new":"x"},"same":{"old":"1","new":"1"},"reason":"y"}}""")
        assertEquals(setOf(Change("Status", "A B", "C"), Change("notes", "", "x"), Change("reason", "", "y")), changesIn(h).toSet())
        assertTrue(changesIn(JSONObject("""{"log_meta":null}""")).isEmpty() && changesIn(JSONObject("""{"log_meta":[]}""")).isEmpty())
    }

    @Test fun `says deployed only when somebody has it`() {
        fun asset(holder: String, type: String, meta: String) = assetOf(JSONObject("""{"id":1,"assigned_to":$holder,"status_label":{"id":1,"name":"L","status_type":"$type","status_meta":"$meta"}}"""))
        assertTrue(asset("""{"id":2,"name":"Sara","type":"user"}""", "deployable", "deployed").isDeployed)
        assertFalse(asset("null", "deployable", "deployable").isDeployed)
        assertFalse(asset("""{"id":2,"name":"Sara","type":"user"}""", "undeployable", "deployed").isDeployed)
    }

    @Test fun `pairs tags and serials of a batch`() {
        fun scan(vararg codes: Pair<String, Boolean?>) = codes.fold(emptyList<NewRow>()) { rows, (c, isTag) -> placeCode(rows, c, isTag)!! }
        val two = listOf(NewRow("T1", "S1"), NewRow("T2", "S2"))
        assertEquals(two, scan("T1" to true, "S1" to false, "T2" to true, "S2" to false))
        assertEquals(two, scan("S1" to false, "T1" to true, "T2" to true, "S2" to false))
        assertEquals(two, scan("T1" to null, "S1" to null, "T2" to null, "S2" to null))
        // A forgotten serial leaves a gap and shifts nothing.
        assertEquals(listOf(NewRow("T1"), NewRow("T2", "S2")), scan("T1" to true, "T2" to true, "S2" to false))
        assertEquals(listOf(NewRow("T1", closed = true), NewRow("T2", "S2")), listOf("S2" to false, "T2" to true).fold(listOf(NewRow("T1", closed = true))) { r, (c, k) -> placeCode(r, c, k)!! })
        assertEquals(null, placeCode(two, "s1", false))
    }

    @Test fun `reads the device in a photo`() {
        assertEquals(NewRow("T1", "S1", true), photoRow(listOf("S1" to false, "T1" to true, "s1" to false)))
        assertEquals(NewRow("T1", "X", true), photoRow(listOf("X" to null, "T1" to true)))
        assertEquals(NewRow("T1", "", true), photoRow(listOf("T1" to true, "S1" to false, "S2" to false)))
        assertEquals(null, photoRow(listOf("X" to null))); assertEquals(null, photoRow(emptyList()))
    }

    @Test fun `reads a pasted list`() {
        assertEquals(listOf(listOf("001", "S1"), listOf("002", "S2"), listOf("003")), pastedLines("Asset Tag,Serial\n001, \"S1\"\r\n\n002\tS2\n003\n"))
        assertEquals(NewRow("001", "S1"), pairOf("001", "S1", true, false)); assertEquals(NewRow("001", "S1"), pairOf("S1", "001", false, true))
        assertEquals(NewRow("001", "S1"), pairOf("S1", "001", null, true)); assertEquals(NewRow("001", "S1"), pairOf("001", "S1", null, null)); assertEquals(NewRow("001", "S1"), pairOf("001", "S1", false, false))
    }

    @Test fun `keeps the details of a batch`() {
        val t = templateOf(JSONObject(Template(mapOf("notes" to "x"), mapOf("model_id" to Option(3, "M"), "company_id" to null), true, false, listOf("Model" to "M"), JSONObject().put("model_id", 3)).toJson().toString()))
        assertEquals(Option(3, "M"), t.picks["model_id"]); assertEquals("x", t.fields["notes"]); assertTrue(t.requestable); assertEquals(listOf("Model" to "M"), t.summary); assertEquals(3, t.body.getInt("model_id"))
    }

    @Test fun `tells tags from serials`() {
        val s = CodeShapes(listOf("000123" to "S5N0CV024605199", "020687" to "322521566333470012", "SHOP-1067" to "5CD1234567", "000700" to "000700", "7" to "123456789", "123456788" to ""))
        listOf("000999", "۰۲۱۰۰۰", "shop-2000", "3").forEach { assertEquals(it, true, s.isTag(it)) }
        listOf("S5N0CV999999999", "322521566333470099", "635123", "NEW-1").forEach { assertEquals(it, false, s.isTag(it)) }
        assertEquals(null, s.isTag("987654321"))
        assertEquals(null, CodeShapes(emptyList()).isTag("000999"))
    }

    @Test fun `joins messages of every shape`() {
        assertEquals("no", messageOf(JSONObject("""{"messages":"no"}""")))
        assertEquals("a\nb", messageOf(JSONObject("""{"messages":{"x":["a"],"y":"b"}}""")))
        assertEquals("", messageOf(JSONObject("""{"messages":null}""")))
    }

    @Test fun `offers only what can be done with the asset`() {
        val free = assetOf(JSONObject("""{"id":1,"asset_tag":"1","name":null,"user_can_checkout":true,"assigned_to":null,"deleted_at":null,"available_actions":{"checkout":true,"checkin":true,"audit":true}}"""))
        assertTrue(free.canCheckout); assertFalse(free.canCheckin); assertEquals("", free.name)
        val held = assetOf(JSONObject("""{"id":1,"asset_tag":"1","user_can_checkout":false,"assigned_to":{"id":2,"name":"Sara","type":"user"},"available_actions":{"checkout":true,"checkin":true}}"""))
        assertFalse(held.canCheckout); assertTrue(held.canCheckin); assertEquals("Sara", held.holder?.name)
    }
}
