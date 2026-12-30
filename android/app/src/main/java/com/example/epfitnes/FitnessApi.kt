package com.example.epfitnes

import okhttp3.Cookie
import okhttp3.CookieJar
import okhttp3.HttpUrl
import okhttp3.OkHttpClient
import okhttp3.ResponseBody
import org.json.JSONObject
import retrofit2.HttpException
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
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

    @FormUrlEncoded
    @POST("api/seja.php")
    suspend fun spremeniSejo(
        @Field("dejanje") dejanje: String,
        @Field("csrf_token") csrfToken: String,
        @Field("email") email: String? = null,
        @Field("geslo") geslo: String? = null
    )
}

// OkHttp shrani sejni piškotek samo v pomnilnik aplikacije.
private class SejniPiskotek : CookieJar {
    private var piskotek: Cookie? = null

    @Synchronized
    override fun saveFromResponse(url: HttpUrl, cookies: List<Cookie>) {
        val prejet = cookies.lastOrNull { it.name() == "PHPSESSID" } ?: return
        piskotek = prejet.takeIf { it.expiresAt() > System.currentTimeMillis() }
    }

    @Synchronized
    override fun loadForRequest(url: HttpUrl): List<Cookie> =
        listOfNotNull(piskotek?.takeIf { it.matches(url) && it.expiresAt() > System.currentTimeMillis() })
}

object ApiClient {
    val api: FitnessApi by lazy {
        val client = OkHttpClient.Builder()
            .cookieJar(SejniPiskotek())
            .followRedirects(false)
            .build()

        Retrofit.Builder()
            .baseUrl(BuildConfig.API_BASE_URL)
            .client(client)
            .addConverterFactory(GsonConverterFactory.create())
            .build()
            .create(FitnessApi::class.java)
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
