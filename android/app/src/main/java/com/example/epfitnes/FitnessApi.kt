package com.example.epfitnes

import okhttp3.OkHttpClient
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import retrofit2.create
import retrofit2.http.GET

interface FitnessApi {
    @GET("api/artikli.php")
    suspend fun getArtikli(): ArtikliResponse
}

object ApiClient {
    //zdle za test: false (HTTP 8080 -> 80)
    //za koncno oddajo: true (HTTPS 8443 -> 443)

    private const val USE_HTTPS = true

    private val  BASE_URL: String
        get() = if (USE_HTTPS){
            "https://localhost:8443/"

        } else {
            "http://10.0.2.2:8080/"
        }

    // TODO (Matija - B5) tukaj zamenjas OkHttpClient() s skupnim
    //HHTPS/CA odjemalcem
    private val httpClient: OkHttpClient by lazy {
        OkHttpClient.Builder().build()
    }
    val api: FitnessApi by lazy {
        Retrofit.Builder()
            .baseUrl(BASE_URL)
            .client(httpClient)
            .addConverterFactory(GsonConverterFactory.create())
            .build()
            .create(FitnessApi::class.java)
    }
}