package com.example.epfitnes

data class ArtikliResponse(
    val artikli: List<Artikel>
)

data class ArtikelResponse(val artikel: Artikel)

data class Artikel(
    val id_artikla: Long,
    val naziv: String,
    val cena: String,
    val kategorija: String,
    val id_slike: Long? = null,
    val opis: String? = null,
    val slike: List<Long>? = null
)
