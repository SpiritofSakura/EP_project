package com.example.epfitnes

import android.graphics.BitmapFactory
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
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext

@Composable
fun PodrobnostiArtiklaScreen(id: Long, nazaj: () -> Unit) {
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
