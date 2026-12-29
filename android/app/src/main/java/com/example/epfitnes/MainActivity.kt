package com.example.epfitnes

import android.os.Bundle
import android.widget.Toast
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.ui.platform.LocalContext
import com.example.epfitnes.ui.theme.EPFitnesTheme

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContent {
            EPFitnesTheme {
                val context = LocalContext.current
                ArtikliScreen(
                    onArtikelClick = { idArtikla ->
                        // TODO (Tjaš - C6): odpri zaslon s podrobnostmi artikla in mu pošlji idArtikla
                        Toast.makeText(
                            context,
                            "Izbran artikel ID: $idArtikla",
                            Toast.LENGTH_SHORT
                        ).show()
                    }
                )
            }
        }
    }
}
