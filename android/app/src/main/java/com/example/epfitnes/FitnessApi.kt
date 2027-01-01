package com.example.epfitnes

import com.google.gson.Gson
import okhttp3.Cookie
import okhttp3.CookieJar
import okhttp3.HttpUrl
import okhttp3.OkHttpClient
import okhttp3.ResponseBody
import org.json.JSONObject
import retrofit2.HttpException
import retrofit2.Response
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import retrofit2.http.Body
import retrofit2.http.Field
import retrofit2.http.FormUrlEncoded
import retrofit2.http.GET
import retrofit2.http.POST
import retrofit2.http.Query
import retrofit2.http.Streaming
import java.net.ConnectException
import javax.net.ssl.SSLException

interface FitnessApi {
    @GET("api/artikli.php")
    suspend fun getArtikli(): ArtikliResponse

    @GET("api/artikel.php")
    suspend fun getArtikel(@Query("id") id: Long): ArtikelResponse

    @Streaming
    @GET("slika.php")
    suspend fun getSlika(@Query("id") id: Long): ResponseBody

    @GET("api/nakupi.php")
    suspend fun getNakupi(): NakupiResponse

    @GET("api/nakupi.php")
    suspend fun getNakup(@Query("id") id: Long): NakupResponse

    @GET("api/seja.php")
    suspend fun getSeja(): SejaResponse

    @GET("api/seja.php")
    suspend fun getStanjeSeje(): Response<StanjeSejeResponse>

    @FormUrlEncoded
    @POST("api/seja.php")
    suspend fun spremeniSejo(
        @Field("dejanje") dejanje: String,
        @Field("csrf_token") csrfToken: String,
        @Field("email") email: String? = null,
        @Field("geslo") geslo: String? = null
    ): SpremembaSejeResponse

    @POST("api/prijava.php")
    suspend fun prijava(@Body zahteva: PrijavaRequest): Response<PrijavaResponse>

    @POST("api/odjava.php")
    suspend fun odjava(): Response<OdjavaResponse>

    @GET("api/profil.php")
    suspend fun getProfil(): Response<ProfilResponse>

    @POST("api/profil.php")
    suspend fun posodobiProfil(@Body zahteva: ProfilUpdateRequest): Response<ProfilUpdateResponse>

    @POST("api/geslo.php")
    suspend fun spremeniGeslo(@Body zahteva: GesloRequest): Response<GesloResponse>

    @GET("api/kosarica.php")
    suspend fun getKosarica(): Response<KosaricaResponse>

    @POST("api/kosarica.php")
    suspend fun posodobiKosarico(@Body zahteva: KosaricaAkcijaRequest): Response<KosaricaResponse>

    @POST("api/narocilo.php")
    suspend fun oddajNarocilo(): Response<OddajaNarocilaResponse>

}

// OkHttp shrani sejni piškotek samo v pomnilnik aplikacije.
private class SejniPiskotek : CookieJar {
    private var piskotek: Cookie? = null

    @Synchronized
    override fun saveFromResponse(url: HttpUrl, cookies: List<Cookie>) {
        val now = System.currentTimeMillis()
        for (cookie in cookies) {
            if (cookie.name() == "PHPSESSID") {
                piskotek = if (cookie.expiresAt() <= now || cookie.value().isEmpty()) {
                    null
                } else {
                    cookie
                }
            }
        }
    }

    @Synchronized
    override fun loadForRequest(url: HttpUrl): List<Cookie> {
        val seja = piskotek ?: return emptyList()
        if (seja.expiresAt() <= System.currentTimeMillis() || !seja.matches(url)) {
            return emptyList()
        }
        return listOf(seja)
    }

    @Synchronized
    fun clear() {
        piskotek = null
    }
}

object ApiClient {
    private val sejniPiskotek = SejniPiskotek()
    private val gson = Gson()

    val api: FitnessApi by lazy {
        val client = OkHttpClient.Builder()
            .cookieJar(sejniPiskotek)
            .followRedirects(false)
            .build()

        Retrofit.Builder()
            .baseUrl(BuildConfig.API_BASE_URL)
            .client(client)
            .addConverterFactory(GsonConverterFactory.create())
            .build()
            .create(FitnessApi::class.java)
    }

    suspend fun spremeniSejo(dejanje: String, email: String? = null, geslo: String? = null) {
        // Za prijavo in odjavo najprej pridobimo žeton trenutne PHP-seje.
        val seja = api.getSeja()
        val odgovor = api.spremeniSejo(dejanje, seja.csrf_token, email, geslo)
        check(odgovor.ok)
    }

    fun clearSession() {
        sejniPiskotek.clear()
    }

    fun parseError(errorJson: String?, privzeto: String): String {
        if (errorJson.isNullOrBlank()) return privzeto
        return try {
            gson.fromJson(errorJson, ApiNapakaResponse::class.java)?.napaka
                ?.takeIf { it.isNotBlank() }
                ?: privzeto
        } catch (_: Exception) {
            privzeto
        }
    }
}

fun sporociloNapake(e: Exception, privzeto: String): String {
    if (e is HttpException) {
        val sporocilo = runCatching {
            val odgovor = e.response()?.errorBody()?.string().orEmpty()
            JSONObject(odgovor).getString("napaka")
        }.getOrNull()
        return sporocilo ?: "$privzeto (HTTP ${e.code()})"
    }
    return when (e) {
        is ConnectException -> "Povezava s trgovino ni uspela. Preveri, ali Apache deluje in so vrata povezana."
        is SSLException -> "Povezava HTTPS ni uspela. Preveri naslov in certifikat trgovine."
        else -> privzeto
    }
}
