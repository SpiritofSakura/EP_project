package com.example.epfitnes

data class ArtikliResponse(
    val artikli: List<Artikel>
)

data class Artikel(
    val id_artikla: Int,
    val naziv: String,
    val cena: String,
    val kategorija: String,
    val id_slike: Int? = null
)