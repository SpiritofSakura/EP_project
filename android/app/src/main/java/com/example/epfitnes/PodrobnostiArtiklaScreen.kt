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
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext

@Composable
fun PodrobnostiArtiklaScreen(id: Long, nazaj: () -> Unit) {
    ZaslonZNaslovom("Podrobnosti artikla", nazaj) {
        NaloziPodatke("Artikla ni mogoče naložiti.", { ApiClient.api.getArtikel(id).artikel }) { artikel ->
            Column(
                modifier = Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp)
            ) {
                Text(artikel.naziv, style = MaterialTheme.typography.headlineSmall)
                Text(artikel.kategorija, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Text("${artikel.cena} €", style = MaterialTheme.typography.titleLarge)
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
    var poskus by remember(id) { mutableIntStateOf(0) }
    var slika by remember(id, poskus) { mutableStateOf<ImageBitmap?>(null) }
    var napaka by remember(id, poskus) { mutableStateOf(false) }

    LaunchedEffect(id, poskus) {
        try {
            slika = withContext(Dispatchers.IO) {
                val bajti = ApiClient.api.getSlika(id).use { it.bytes() }
                val mere = BitmapFactory.Options().apply { inJustDecodeBounds = true }
                BitmapFactory.decodeByteArray(bajti, 0, bajti.size, mere)
                val nastavitve = BitmapFactory.Options().apply { inSampleSize = 1 }
                // Za prikaz na telefonu zadošča pomanjšana slika.
                while (maxOf(mere.outWidth, mere.outHeight) / nastavitve.inSampleSize > 1600) {
                    nastavitve.inSampleSize *= 2
                }
                BitmapFactory.decodeByteArray(bajti, 0, bajti.size, nastavitve)?.asImageBitmap()
            }
            napaka = slika == null
        } catch (e: CancellationException) {
            throw e
        } catch (_: Exception) {
            napaka = true
        }
    }
    Box(Modifier.fillMaxWidth().height(260.dp), contentAlignment = Alignment.Center) {
        val pripravljena = slika
        when {
            pripravljena != null -> Image(pripravljena, opis, Modifier.fillMaxSize(), contentScale = ContentScale.Fit)
            napaka -> ObvestiloSPonovitvijo("Slike ni mogoče prikazati.") { poskus++ }
            else -> CircularProgressIndicator()
        }
    }
}
