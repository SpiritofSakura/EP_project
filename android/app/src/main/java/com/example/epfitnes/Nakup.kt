package com.example.epfitnes

data class NakupiResponse(val nakupi: List<Nakup>)
data class NakupResponse(val nakup: Nakup)
data class SejaResponse(val csrf_token: String)
data class SpremembaSejeResponse(val ok: Boolean)

data class Nakup(
    val id_narocila: Long,
    val datum: String,
    val status: String,
    val skupaj: String,
    val postavke: List<PostavkaNakupa>?
)

data class PostavkaNakupa(
    val naziv: String,
    val kolicina: Long,
    val cena_ob_nakupu: String,
    val znesek: String
)
