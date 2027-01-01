package com.example.epfitnes

import android.widget.Toast
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.launch

@Composable
fun KosaricaScreen(
    prijavljenUporabnik: Uporabnik?,
    onPrijavaClick: () -> Unit,
    onOdpriNakupe: () -> Unit,
    onKosaricaPosodobljena: (Int) -> Unit,
    onNazaj: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()

    var kosarica by remember { mutableStateOf<KosaricaResponse?>(null) }
    var nalaganje by remember { mutableStateOf(true) }
    var posodabljanje by remember { mutableStateOf(false) }
    var napaka by remember { mutableStateOf<String?>(null) }

    var pokaziPotrditev by remember { mutableStateOf(false) }
    var oddajaVTeku by remember { mutableStateOf(false) }
    var oddanoNarocilo by remember { mutableStateOf<OddajaNarocilaResponse?>(null) }

    suspend fun naloziKosarico() {
        nalaganje = true
        napaka = null
        try {
            val odgovor = ApiClient.api.getKosarica()
            if (odgovor.isSuccessful) {
                val telo = odgovor.body() ?: KosaricaResponse()
                kosarica = telo
                onKosaricaPosodobljena(telo.stevilo_kosov)
            } else {
                napaka = ApiClient.parseError(
                    odgovor.errorBody()?.string(),
                    "Košarice ni mogoče naložiti."
                )
            }
        } catch (e: Exception) {
            napaka = sporociloNapake(e, "Košarice ni mogoče naložiti.")
        } finally {
            nalaganje = false
        }
    }

    fun izvediAkcijo(zahteva: KosaricaAkcijaRequest) {
        scope.launch {
            posodabljanje = true
            try {
                val odgovor = ApiClient.api.posodobiKosarico(zahteva)
                if (odgovor.isSuccessful) {
                    val telo = odgovor.body() ?: KosaricaResponse()
                    kosarica = telo
                    onKosaricaPosodobljena(telo.stevilo_kosov)

                } else {
                    val msg = ApiClient.parseError(
                        odgovor.errorBody()?.string(),
                        "Posodobitev košarice ni uspela."
                    )
                    Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                }
            } catch (e: Exception) {
                Toast.makeText(
                    context,
                    sporociloNapake(e, "Posodobitev košarice ni uspela."),
                    Toast.LENGTH_SHORT
                ).show()
            } finally {
                posodabljanje = false
            }
        }
    }

    fun oddajNarocilo() {
        scope.launch {
            oddajaVTeku = true
            try {
                val odgovor = ApiClient.api.oddajNarocilo()
                val telo = odgovor.body()
                if (odgovor.isSuccessful && telo != null) {
                    pokaziPotrditev = false
                    oddanoNarocilo = telo
                    kosarica = KosaricaResponse()
                    onKosaricaPosodobljena(0)
                } else {
                    val msg = ApiClient.parseError(
                        odgovor.errorBody()?.string(),
                        "Oddaja naročila ni uspela."
                    )
                    Toast.makeText(context, msg, Toast.LENGTH_LONG).show()
                }
            } catch (e: Exception) {
                Toast.makeText(
                    context,
                    sporociloNapake(e, "Oddaja naročila ni uspela."),
                    Toast.LENGTH_LONG
                ).show()
            } finally {
                oddajaVTeku = false
            }
        }
    }

    LaunchedEffect(prijavljenUporabnik) {
        if (prijavljenUporabnik != null) {
            naloziKosarico()
        } else {
            nalaganje = false
        }
    }

    ZaslonZNaslovom("Košarica", onNazaj) {
        when {
            prijavljenUporabnik == null -> {
                Column(
                    modifier = Modifier.fillMaxSize().padding(24.dp),
                    verticalArrangement = Arrangement.Center,
                    horizontalAlignment = Alignment.CenterHorizontally
                ) {
                    Text(
                        text = "Za uporabo košarice se morate prijaviti.",
                        style = MaterialTheme.typography.bodyLarge
                    )
                    Spacer(Modifier.height(16.dp))
                    Button(onClick = onPrijavaClick) {
                        Text("Prijava")
                    }
                }
            }

            oddanoNarocilo != null -> {
                val uspeh = oddanoNarocilo!!
                Column(
                    modifier = Modifier.fillMaxSize().padding(24.dp),
                    verticalArrangement = Arrangement.Center,
                    horizontalAlignment = Alignment.CenterHorizontally
                ) {
                    Text(
                        text = "Naročilo uspešno oddano!",
                        style = MaterialTheme.typography.headlineSmall,
                        fontWeight = FontWeight.Bold
                    )
                    Spacer(Modifier.height(12.dp))
                    Text("Številka naročila: #${uspeh.id_narocila}")
                    Text("Skupni znesek: ${evri(uspeh.skupaj)}", fontWeight = FontWeight.SemiBold)
                    Spacer(Modifier.height(24.dp))
                    Button(
                        onClick = onOdpriNakupe,
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Text("Poglej moje nakupe")
                    }
                    Spacer(Modifier.height(8.dp))
                    OutlinedButton(
                        onClick = onNazaj,
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Text("Nazaj v trgovino")
                    }
                }
            }

            nalaganje -> {
                Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator()
                }
            }

            napaka != null -> {
                Column(
                    modifier = Modifier.fillMaxSize().padding(24.dp),
                    verticalArrangement = Arrangement.Center,
                    horizontalAlignment = Alignment.CenterHorizontally
                ) {
                    Text(napaka!!, color = MaterialTheme.colorScheme.error)
                    Spacer(Modifier.height(16.dp))
                    Button(onClick = { scope.launch { naloziKosarico() } }) {
                        Text("Poskusi znova")
                    }
                }
            }

            kosarica == null || kosarica!!.postavke.isEmpty() -> {
                Column(
                    modifier = Modifier.fillMaxSize().padding(24.dp),
                    verticalArrangement = Arrangement.Center,
                    horizontalAlignment = Alignment.CenterHorizontally
                ) {
                    Text(
                        text = "Vaša košarica je prazna.",
                        style = MaterialTheme.typography.titleMedium
                    )
                    Spacer(Modifier.height(12.dp))
                    OutlinedButton(onClick = onNazaj) {
                        Text("Nazaj v katalog")
                    }
                }
            }

            else -> {
                val trenutna = kosarica!!
                Column(modifier = Modifier.fillMaxSize()) {
                    LazyColumn(
                        modifier = Modifier.weight(1f).fillMaxWidth(),
                        contentPadding = PaddingValues(16.dp),
                        verticalArrangement = Arrangement.spacedBy(12.dp)
                    ) {
                        items(trenutna.postavke, key = { it.id_artikla }) { postavka ->
                            PostavkaKosariceCard(
                                postavka = postavka,
                                onemogoceno = posodabljanje || oddajaVTeku,
                                onZmanjsaj = {
                                    izvediAkcijo(
                                        KosaricaAkcijaRequest(
                                            akcija = "posodobi",
                                            id_artikla = postavka.id_artikla,
                                            kolicina = postavka.kolicina - 1
                                        )
                                    )
                                },
                                onPovecaj = {
                                    izvediAkcijo(
                                        KosaricaAkcijaRequest(
                                            akcija = "posodobi",
                                            id_artikla = postavka.id_artikla,
                                            kolicina = postavka.kolicina + 1
                                        )
                                    )
                                },
                                onOdstrani = {
                                    izvediAkcijo(
                                        KosaricaAkcijaRequest(
                                            akcija = "odstrani",
                                            id_artikla = postavka.id_artikla
                                        )
                                    )
                                }
                            )
                        }
                    }

                    Surface(tonalElevation = 3.dp, modifier = Modifier.fillMaxWidth()) {
                        Column(
                            modifier = Modifier.padding(16.dp),
                            verticalArrangement = Arrangement.spacedBy(10.dp)
                        ) {
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Text(
                                    text = "Skupaj (${trenutna.stevilo_kosov} kos):",
                                    style = MaterialTheme.typography.titleMedium
                                )
                                Text(
                                    text = evri(trenutna.skupaj),
                                    style = MaterialTheme.typography.titleLarge,
                                    fontWeight = FontWeight.Bold,
                                    color = MaterialTheme.colorScheme.primary
                                )
                            }

                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.spacedBy(8.dp)
                            ) {
                                OutlinedButton(
                                    onClick = { izvediAkcijo(KosaricaAkcijaRequest(akcija = "izprazni")) },
                                    enabled = !posodabljanje && !oddajaVTeku,
                                    modifier = Modifier.weight(1f)
                                ) {
                                    Text("Izprazni")
                                }
                                Button(
                                    onClick = { pokaziPotrditev = true },
                                    enabled = !posodabljanje && !oddajaVTeku,
                                    modifier = Modifier.weight(1.5f)
                                ) {
                                    Text("Oddaj naročilo")
                                }
                            }
                        }
                    }
                }

                if (pokaziPotrditev) {
                    AlertDialog(
                        onDismissRequest = { if (!oddajaVTeku) pokaziPotrditev = false },
                        title = { Text("Potrditev naročila") },
                        text = {
                            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                Text("Pregled naročila za ${prijavljenUporabnik.ime} ${prijavljenUporabnik.priimek}:")
                                Spacer(Modifier.height(4.dp))
                                trenutna.postavke.forEach { p ->
                                    Text("• ${p.naziv} (${p.kolicina}×) — ${evri(p.znesek)}")
                                }
                                Spacer(Modifier.height(8.dp))
                                Text(
                                    text = "Skupaj za plačilo: ${evri(trenutna.skupaj)}",
                                    fontWeight = FontWeight.Bold
                                )
                            }
                        },
                        confirmButton = {
                            Button(
                                onClick = { oddajNarocilo() },
                                enabled = !oddajaVTeku
                            ) {
                                Text(if (oddajaVTeku) "Oddajam..." else "Potrdi in oddaj")
                            }
                        },
                        dismissButton = {
                            TextButton(
                                onClick = { pokaziPotrditev = false },
                                enabled = !oddajaVTeku
                            ) {
                                Text("Prekliči")
                            }
                        }
                    )
                }
            }
        }
    }
}

@Composable
private fun PostavkaKosariceCard(
    postavka: PostavkaKosarice,
    onemogoceno: Boolean,
    onZmanjsaj: () -> Unit,
    onPovecaj: () -> Unit,
    onOdstrani: () -> Unit
) {
    Card(
        modifier = Modifier.fillMaxWidth(),
        elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
    ) {
        Column(
            modifier = Modifier.fillMaxWidth().padding(14.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.Top
            ) {
                Column(modifier = Modifier.weight(1f)) {
                    Text(
                        text = postavka.naziv,
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.SemiBold
                    )
                    Text(
                        text = "${evri(postavka.cena)} / kos",
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
                Text(
                    text = evri(postavka.znesek),
                    style = MaterialTheme.typography.titleMedium,
                    fontWeight = FontWeight.Bold,
                    color = MaterialTheme.colorScheme.primary
                )
            }

            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically
            ) {
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    OutlinedButton(
                        onClick = onZmanjsaj,
                        enabled = !onemogoceno,
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 4.dp)
                    ) {
                        Text("-")
                    }
                    Text(
                        text = postavka.kolicina.toString(),
                        style = MaterialTheme.typography.titleMedium,
                        fontWeight = FontWeight.Medium
                    )
                    OutlinedButton(
                        onClick = onPovecaj,
                        enabled = !onemogoceno && postavka.kolicina < 99,
                        contentPadding = PaddingValues(horizontal = 12.dp, vertical = 4.dp)
                    ) {
                        Text("+")
                    }
                }

                TextButton(
                    onClick = onOdstrani,
                    enabled = !onemogoceno
                ) {
                    Text("Odstrani", color = MaterialTheme.colorScheme.error)
                }
            }
        }
    }
}
