package com.example.epfitnes

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.saveable.rememberSaveableStateHolder
import com.example.epfitnes.ui.theme.EPFitnesTheme

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContent {
            EPFitnesTheme {
                var artikelId by rememberSaveable { mutableStateOf<Long?>(null) }
                var odprtiNakupi by rememberSaveable { mutableStateOf(false) }
                val stanje = rememberSaveableStateHolder()
                val id = artikelId

                BackHandler(enabled = id != null || odprtiNakupi) {
                    artikelId = null
                    odprtiNakupi = false
                }

                when {
                    id != null -> key(id) { PodrobnostiArtiklaScreen(id) { artikelId = null } }
                    odprtiNakupi -> NakupiScreen { odprtiNakupi = false }
                    else -> stanje.SaveableStateProvider("katalog") {
                        ArtikliScreen(
                            onArtikelClick = { artikelId = it },
                            onNakupiClick = { odprtiNakupi = true }
                        )
                    }
                }
            }
        }
    }
}
