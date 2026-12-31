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

                BackHandler(enabled = id != null || odprtiNakupi || odprtaPrijava || odprtProfil) {
                    artikelId = null
                    odprtiNakupi = false
                    odprtaPrijava = false
                    odprtProfil = false
                }

                when {
                    id != null -> key(id) {
                        PodrobnostiArtiklaScreen(id) { artikelId = null }
                    }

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
