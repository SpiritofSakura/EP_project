package com.example.epfitnes

data class Uporabnik(
    val id_uporabnika: Int,
    val ime: String,
    val priimek: String,
    val email: String,
    val id_vloge: Int
)

data class PrijavaRequest(
    val email: String,
    val geslo: String
)

data class PrijavaResponse(
    val ok: Boolean = false,
    val uporabnik: Uporabnik? = null,
    val napaka: String? = null
)

data class StanjeSejeResponse(
    val prijavljen: Boolean = false,
    val uporabnik: Uporabnik? = null
)

data class OdjavaResponse(
    val ok: Boolean = false,
    val sporocilo: String? = null,
    val napaka: String? = null
)

data class Posta(
    val postna_stevilka: String,
    val naziv: String
)

data class ProfilPodatki(
    val id_uporabnika: Int,
    val id_vloge: Int,
    val ime: String,
    val priimek: String,
    val email: String,
    val ulica: String,
    val hisna_stevilka: String,
    val postna_stevilka: String,
    val posta_naziv: String
)

data class ProfilResponse(
    val ok: Boolean = false,
    val profil: ProfilPodatki? = null,
    val poste: List<Posta> = emptyList(),
    val napaka: String? = null
)

data class ProfilUpdateRequest(
    val ime: String,
    val priimek: String,
    val email: String,
    val ulica: String,
    val hisna_stevilka: String,
    val postna_stevilka: String
)

data class ProfilUpdateResponse(
    val ok: Boolean = false,
    val sporocilo: String? = null,
    val profil: ProfilPodatki? = null,
    val uporabnik: Uporabnik? = null,
    val napaka: String? = null
)

data class GesloRequest(
    val trenutno_geslo: String,
    val novo_geslo: String,
    val potrdi_geslo: String
)

data class GesloResponse(
    val ok: Boolean = false,
    val sporocilo: String? = null,
    val napaka: String? = null
)

data class ApiNapakaResponse(
    val napaka: String? = null
)
