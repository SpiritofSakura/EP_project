package com.example.epfitnes

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.launch

@Composable
fun NakupiScreen(nazaj: () -> Unit) {
    var potrebujePrijavo by remember { mutableStateOf(false) }
    var izbraniNakup by rememberSaveable { mutableStateOf<Long?>(null) }
    val id = izbraniNakup
    fun prikaziPrijavo() {
        izbraniNakup = null
        potrebujePrijavo = true
    }

    BackHandler(enabled = id != null) { izbraniNakup = null }

    when {
        potrebujePrijavo -> ZaslonZNaslovom("Prijava za pregled nakupov", nazaj) {
            PrijavaZaNakupe { potrebujePrijavo = false }
        }
        id != null -> ZaslonZNaslovom("Naročilo #$id", { izbraniNakup = null }) {
            key(id) {
                NaloziPodatke(
                    privzetaNapaka = "Naročila ni mogoče naložiti.",
                    nalozi = { ApiClient.api.getNakup(id).nakup },
                    obZavrnitvi = { prikaziPrijavo() }
                ) { nakup -> PodrobnostiNakupa(nakup) }
            }
        }
        else -> ZaslonZNaslovom("Moji nakupi", nazaj) {
            NaloziPodatke(
                privzetaNapaka = "Nakupov ni mogoče naložiti.",
                nalozi = { ApiClient.api.getNakupi().nakupi },
                obZavrnitvi = { prikaziPrijavo() }
            ) { nakupi ->
                SeznamNakupov(
                    nakupi = nakupi,
                    odpri = { izbraniNakup = it },
                    odjavljen = { prikaziPrijavo() }
                )
            }
        }
    }
}

@Composable
private fun PrijavaZaNakupe(prijavljen: () -> Unit) {
    var email by rememberSaveable { mutableStateOf("") }
    var geslo by remember { mutableStateOf("") }
    var napaka by remember { mutableStateOf<String?>(null) }
    var cakam by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        Text("Uporabi potrjen račun stranke iz spletne trgovine.")
        OutlinedTextField(
            value = email, onValueChange = { email = it }, label = { Text("E-pošta") },
            singleLine = true, modifier = Modifier.fillMaxWidth(), enabled = !cakam,
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email)
        )
        OutlinedTextField(
            value = geslo, onValueChange = { geslo = it }, label = { Text("Geslo") },
            singleLine = true, modifier = Modifier.fillMaxWidth(), enabled = !cakam,
            visualTransformation = PasswordVisualTransformation(),
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password)
        )
        napaka?.let { Text(it, color = MaterialTheme.colorScheme.error) }
        Button(
            enabled = !cakam && email.isNotBlank() && geslo.isNotEmpty(),
            onClick = {
                cakam = true
                napaka = null
                scope.launch {
                    try {
                        ApiClient.spremeniSejo("prijava", email.trim(), geslo)
                        geslo = ""
                        prijavljen()
                    } catch (e: CancellationException) {
                        throw e
                    } catch (e: Exception) {
                        napaka = sporociloNapake(e, "Prijava ni uspela.")
                    } finally {
                        cakam = false
                    }
                }
            }
        ) { Text(if (cakam) "Prijavljam …" else "Prijavi se") }
    }
}

@Composable
private fun SeznamNakupov(nakupi: List<Nakup>, odpri: (Long) -> Unit, odjavljen: () -> Unit) {
    var cakam by remember { mutableStateOf(false) }
    var napaka by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()
    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            TextButton(
                enabled = !cakam,
                onClick = {
                    cakam = true
                    napaka = null
                    scope.launch {
                        try {
                            ApiClient.spremeniSejo("odjava")
                            odjavljen()
                        } catch (e: CancellationException) {
                            throw e
                        } catch (e: Exception) {
                            napaka = sporociloNapake(e, "Odjava ni uspela.")
                        } finally {
                            cakam = false
                        }
                    }
                }
            ) { Text("Odjava") }
            napaka?.let { Text(it, color = MaterialTheme.colorScheme.error) }
            if (nakupi.isEmpty()) Text("Nimaš še nobenega naročila.")
        }
        items(nakupi, key = { it.id_narocila }) { nakup ->
            Card(onClick = { odpri(nakup.id_narocila) }, enabled = !cakam) {
                Column(Modifier.fillMaxWidth().padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    Text("Naročilo #${nakup.id_narocila}", style = MaterialTheme.typography.titleMedium)
                    Text(nakup.datum)
                    Text("${nakup.status.replaceFirstChar { it.uppercase() }} · ${evri(nakup.skupaj)}")
                }
            }
        }
    }
}

@Composable
private fun PodrobnostiNakupa(nakup: Nakup) {
    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        contentPadding = PaddingValues(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        item {
            Text(nakup.datum)
            Text(nakup.status.replaceFirstChar { it.uppercase() })
            Spacer(Modifier.height(12.dp))
            Text("Skupaj ${evri(nakup.skupaj)}", style = MaterialTheme.typography.titleLarge)
            if (nakup.postavke.isNullOrEmpty()) Text("Naročilo nima postavk.")
        }
        items(nakup.postavke.orEmpty()) { postavka ->
            Card {
                Column(Modifier.fillMaxWidth().padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    Text(postavka.naziv, style = MaterialTheme.typography.titleMedium)
                    Text("${postavka.kolicina} × ${evri(postavka.cena_ob_nakupu)}")
                    Text(evri(postavka.znesek))
                }
            }
        }
    }
}
