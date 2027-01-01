package com.example.epfitnes

data class KosaricaResponse(
    val postavke: List<PostavkaKosarice> = emptyList(),
    val skupaj: String = "0.00" ,
    val stevilo_kosov: Int = 0
)

data class PostavkaKosarice(
    val id_artikla: Long,
    val naziv: String,
    val cena: String,
    val kolicina: Int,
    val znesek: String
)

data class KosaricaAkcijaRequest(
    val akcija: String,
    val id_artikla: Long? = null,
    val kolicina: Int? = null
)

data class OddajaNarocilaResponse(
    val id_narocila: Long,
    val skupaj: String,
    val sporocilo: String
)