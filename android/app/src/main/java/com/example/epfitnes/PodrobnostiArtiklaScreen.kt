package com.example.epfitnes

import android.graphics.BitmapFactory
import android.widget.Toast
import androidx.compose.foundation.Image
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

@Composable
fun PodrobnostiArtiklaScreen(
    id: Long,
    prijavljenUporabnik: Uporabnik?,
    onPrijavaClick: () -> Unit,
    onOdpriKosarico: () -> Unit,
    onKosaricaPosodobljena: (Int) -> Unit,
    nazaj: () -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var kolicina by rememberSaveable { mutableIntStateOf(1) }
    var dodajanjeVTeku by remember { mutableStateOf(false) }

    ZaslonZNaslovom("Podrobnosti artikla", nazaj) {
        NaloziPodatke(
            privzetaNapaka = "Artikla ni mogoče naložiti.",
            nalozi = { ApiClient.api.getArtikel(id).artikel }
        ) { artikel ->
            Column(
                modifier = Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp)
            ) {
                Text(artikel.naziv, style = MaterialTheme.typography.headlineSmall)
                Text(artikel.kategorija, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text(evri(artikel.cena), style = MaterialTheme.typography.titleLarge)
                Galerija(artikel.slike ?: listOfNotNull(artikel.id_slike), artikel.naziv)
                Text(artikel.opis.orEmpty(), style = MaterialTheme.typography.bodyLarge)

                Spacer(Modifier.height(8.dp))

                if (prijavljenUporabnik == null) {
                    OutlinedButton(
                        onClick = onPrijavaClick,
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Text("Prijavite se za dodajanje v košarico")
                    }
                } else {
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        OutlinedButton(
                            onClick = { if (kolicina > 1) kolicina-- },
                            enabled = !dodajanjeVTeku && kolicina > 1,
                            contentPadding = PaddingValues(horizontal = 14.dp)
                        ) {
                            Text("-")
                        }
                        Text(
                            text = kolicina.toString(),
                            style = MaterialTheme.typography.titleMedium
                        )
                        OutlinedButton(
                            onClick = { if (kolicina < 99) kolicina++ },
                            enabled = !dodajanjeVTeku && kolicina < 99,
                            contentPadding = PaddingValues(horizontal = 14.dp)
                        ) {
                            Text("+")
                        }
                        Button(
                            onClick = {
                                scope.launch {
                                    dodajanjeVTeku = true
                                    try {
                                        val odgovor = ApiClient.api.posodobiKosarico(
                                            KosaricaAkcijaRequest(
                                                akcija = "dodaj",
                                                id_artikla = artikel.id_artikla,
                                                kolicina = kolicina
                                            )
                                        )
                                        if (odgovor.isSuccessful) {
                                            odgovor.body()?.let { onKosaricaPosodobljena(it.stevilo_kosov) }
                                            Toast.makeText(
                                                context,
                                                "Dodano v košarico (${kolicina}×).",
                                                Toast.LENGTH_SHORT
                                            ).show()
                                        } else {
                                            val msg = ApiClient.parseError(
                                                odgovor.errorBody()?.string(),
                                                "Dodajanje v košarico ni uspelo."
                                            )
                                            Toast.makeText(context, msg, Toast.LENGTH_SHORT).show()
                                        }
                                    } catch (e: Exception) {
                                        Toast.makeText(
                                            context,
                                            sporociloNapake(e, "Dodajanje v košarico ni uspelo."),
                                            Toast.LENGTH_SHORT
                                        ).show()
                                    } finally {
                                        dodajanjeVTeku = false
                                    }
                                }
                            },
                            enabled = !dodajanjeVTeku,
                            modifier = Modifier.weight(1f)
                        ) {
                            Text(if (dodajanjeVTeku) "Dodajam..." else "V košarico")
                        }
                    }

                    TextButton(
                        onClick = onOdpriKosarico,
                        modifier = Modifier.align(Alignment.End)
                    ) {
                        Text("Odpri košarico")
                    }
                }
            }
        }
    }
}

@Composable
private fun Galerija(slike: List<Long>, naziv: String) {
    if (slike.isEmpty()) return
    var indeks by rememberSaveable { mutableIntStateOf(0) }
    val izbrana = indeks.coerceIn(slike.indices)
    SlikaArtikla(slike[izbrana], "Slika ${izbrana + 1} od ${slike.size}: $naziv")

    if (slike.size > 1) {
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically
        ) {
            TextButton(onClick = { indeks = izbrana - 1 }, enabled = izbrana > 0) { Text("Prejšnja") }
            Text("${izbrana + 1} / ${slike.size}")
            TextButton(onClick = { indeks = izbrana + 1 }, enabled = izbrana < slike.lastIndex) { Text("Naslednja") }
        }
    }
}

@Composable
private fun SlikaArtikla(id: Long, opis: String) {
    Box(Modifier.fillMaxWidth().height(260.dp), contentAlignment = Alignment.Center) {
        // Ob menjavi slike prekličemo prejšnje nalaganje.
        key(id) {
            NaloziPodatke(
                privzetaNapaka = "Slike ni mogoče prikazati.",
                nalozi = { naloziSliko(id) }
            ) { slika ->
                Image(slika, opis, Modifier.fillMaxSize(), contentScale = ContentScale.Fit)
            }
        }
    }
}

private suspend fun naloziSliko(id: Long): ImageBitmap = withContext(Dispatchers.IO) {
    val bajti = ApiClient.api.getSlika(id).use { it.bytes() }
    val mere = BitmapFactory.Options().apply { inJustDecodeBounds = true }
    BitmapFactory.decodeByteArray(bajti, 0, bajti.size, mere)

    // Večje slike pomanjšamo že pri branju, da na telefonu porabijo manj pomnilnika.
    val nastavitve = BitmapFactory.Options().apply { inSampleSize = 1 }
    val daljsaStranica = maxOf(mere.outWidth, mere.outHeight)
    while (daljsaStranica / nastavitve.inSampleSize > 1600) {
        nastavitve.inSampleSize *= 2
    }

    val slika = BitmapFactory.decodeByteArray(bajti, 0, bajti.size, nastavitve)
    requireNotNull(slika).asImageBitmap()
}
