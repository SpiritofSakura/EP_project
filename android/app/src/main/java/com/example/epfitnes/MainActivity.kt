package com.example.epfitnes

import android.os.Bundle
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.saveable.rememberSaveableStateHolder
import androidx.compose.ui.platform.LocalContext
import com.example.epfitnes.ui.theme.EPFitnesTheme
import kotlinx.coroutines.launch

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContent {
            EPFitnesTheme {
                val context = LocalContext.current
                val scope = rememberCoroutineScope()

                var artikelId by rememberSaveable { mutableStateOf<Long?>(null) }
                var odprtiNakupi by rememberSaveable { mutableStateOf(false) }
                var odprtaPrijava by rememberSaveable { mutableStateOf(false) }
                var odprtProfil by rememberSaveable { mutableStateOf(false) }
                var odprtaKosarica by rememberSaveable { mutableStateOf(false) }
                var steviloVKosarici by remember { mutableIntStateOf(0) }
                var prijavljenUporabnik by remember { mutableStateOf<Uporabnik?>(null) }
                var odjavaVTeku by remember { mutableStateOf(false) }

                val stanje = rememberSaveableStateHolder()
                val id = artikelId

                suspend fun osveziSejo() {
                    try {
                        val odgovor = ApiClient.api.getStanjeSeje()
                        val telo = odgovor.body()
                        prijavljenUporabnik = if (odgovor.isSuccessful && telo?.prijavljen == true) {
                            telo.uporabnik
                        } else {
                            null
                        }
                    } catch (_: Exception) {
                        // Če strežnik trenutno ni dosegljiv, pustimo obstoječe stanje
                    }
                }

                LaunchedEffect(Unit) {
                    osveziSejo()
                }

                LaunchedEffect(prijavljenUporabnik) {
                    if (prijavljenUporabnik == null) {
                        steviloVKosarici = 0
                    } else {
                        try {
                            val odgovor = ApiClient.api.getKosarica()
                            if (odgovor.isSuccessful) {
                                steviloVKosarici = odgovor.body()?.stevilo_kosov ?: 0
                            }
                        } catch (_: Exception) {
                            // Pustimo zadnje znano stanje
                        }
                    }
                }

                BackHandler(
                    enabled = id != null || odprtiNakupi || odprtaPrijava || odprtProfil || odprtaKosarica
                ) {
                    artikelId = null
                    odprtiNakupi = false
                    odprtaPrijava = false
                    odprtProfil = false
                    odprtaKosarica = false
                }

                when {
                    id != null -> key(id) {
                        PodrobnostiArtiklaScreen(
                            id = id,
                            prijavljenUporabnik = prijavljenUporabnik,
                            onPrijavaClick = {
                                artikelId = null
                                odprtaPrijava = true
                            },
                            onOdpriKosarico = {
                                artikelId = null
                                odprtaKosarica = true
                            },
                            onKosaricaPosodobljena = { steviloVKosarici = it },
                            nazaj = { artikelId = null }
                        )
                    }

                    odprtaKosarica -> KosaricaScreen(
                        prijavljenUporabnik = prijavljenUporabnik,
                        onPrijavaClick = {
                            odprtaKosarica = false
                            odprtaPrijava = true
                        },
                        onOdpriNakupe = {
                            odprtaKosarica = false
                            odprtiNakupi = true
                        },
                        onKosaricaPosodobljena = { steviloVKosarici = it },
                        onNazaj = { odprtaKosarica = false }
                    )

                    odprtiNakupi -> NakupiScreen {
                        odprtiNakupi = false
                        scope.launch { osveziSejo() }
                    }

                    odprtaPrijava -> PrijavaScreen(
                        onPrijavaUspeh = { uporabnik ->
                            prijavljenUporabnik = uporabnik
                            odprtaPrijava = false
                            Toast.makeText(
                                context,
                                "Prijavljeni kot ${uporabnik.ime} ${uporabnik.priimek}",
                                Toast.LENGTH_SHORT
                            ).show()
                        },
                        onNazaj = { odprtaPrijava = false }
                    )

                    odprtProfil -> ProfilScreen(
                        onProfilPosodobljen = { posodobljen ->
                            prijavljenUporabnik = posodobljen
                        },
                        onNazaj = { odprtProfil = false }
                    )

                    else -> stanje.SaveableStateProvider("katalog") {
                        ArtikliScreen(
                            onArtikelClick = { artikelId = it },
                            onNakupiClick = { odprtiNakupi = true },
                            onKosaricaClick = { odprtaKosarica = true },
                            steviloVKosarici = steviloVKosarici,
                            prijavljenUporabnik = prijavljenUporabnik,
                            onPrijavaClick = { odprtaPrijava = true },
                            onProfilClick = { odprtProfil = true },
                            onOdjavaClick = {
                                scope.launch {
                                    odjavaVTeku = true
                                    try {
                                        ApiClient.api.odjava()
                                    } catch (_: Exception) {
                                        // Sejo počistimo tudi lokalno
                                    } finally {
                                        ApiClient.clearSession()
                                        prijavljenUporabnik = null
                                        odjavaVTeku = false
                                        Toast.makeText(
                                            context,
                                            "Uspešno ste se odjavili.",
                                            Toast.LENGTH_SHORT
                                        ).show()
                                    }
                                }
                            },
                            odjavaVTeku = odjavaVTeku
                        )
                    }
                }
            }
        }
    }
}
