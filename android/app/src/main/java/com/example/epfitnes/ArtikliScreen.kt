package com.example.epfitnes

import androidx.compose.foundation.Image
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp


@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ArtikliScreen(
    onArtikelClick: (Long) -> Unit,
    onNakupiClick: () -> Unit,
    onKosaricaClick: () -> Unit,
    steviloVKosarici: Int,
    prijavljenUporabnik: Uporabnik?,
    onPrijavaClick: () -> Unit,
    onProfilClick: () -> Unit,
    onOdjavaClick: () -> Unit,
    odjavaVTeku: Boolean = false,
    modifier: Modifier = Modifier
)
 {
    Scaffold(
        topBar = {
            TopAppBar(
                title = {
                    Column {
                        Image(
                            painter = painterResource(id = R.drawable.logo),
                            contentDescription = "TMG power",
                            modifier = Modifier
                                .width(88.dp)
                                .height(40.dp),
                            contentScale = ContentScale.Crop
                        )
                        if (prijavljenUporabnik != null) {
                            Text(
                                text = "Pozdravljen, ${prijavljenUporabnik.ime} ${prijavljenUporabnik.priimek}",
                                style = MaterialTheme.typography.bodySmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant
                            )
                        }
                    }
                },
                actions = {
                    TextButton(
                        onClick = onNakupiClick,
                        contentPadding = PaddingValues(horizontal = 8.dp)
                    ) {
                        Text("Nakupi")
                    }
                    if (prijavljenUporabnik == null) {
                        TextButton(
                            onClick = onPrijavaClick,
                            contentPadding = PaddingValues(horizontal = 8.dp)
                        ) {
                            Text("Prijava")
                        }
                    } else {
                        TextButton(
                            onClick = onProfilClick,
                            enabled = !odjavaVTeku,
                            contentPadding = PaddingValues(horizontal = 8.dp)
                        ) {
                            Text("Profil")
                        }
                        TextButton(
                            onClick = onOdjavaClick,
                            enabled = !odjavaVTeku,
                            contentPadding = PaddingValues(horizontal = 8.dp)
                        ) {
                            Text(if (odjavaVTeku) "..." else "Odjava")
                        }
                    }
                }
            )
        },
        floatingActionButton = {
            ExtendedFloatingActionButton(onClick = onKosaricaClick) {
                Text(if (steviloVKosarici > 0) "Košarica ($steviloVKosarici)" else "Košarica")
            }
        },
        modifier = modifier
    ) { innerPadding ->
        Box(Modifier.fillMaxSize().padding(innerPadding)) {
            NaloziPodatke(
                privzetaNapaka = "Artiklov ni mogoče naložiti.",
                nalozi = { ApiClient.api.getArtikli().artikli }
            ) { artikli ->
                if (artikli.isEmpty()) {
                    Text("Trenutno ni aktivnih artiklov.", Modifier.align(Alignment.Center))
                } else {
                    SeznamArtiklov(artikli, onArtikelClick)
                }
            }
        }
    }
}

@Composable
private fun SeznamArtiklov(artikli: List<Artikel>, onArtikelClick: (Long) -> Unit) {
    var kategorija by rememberSaveable { mutableStateOf("Vse") }
    val kategorije = remember(artikli) {
        listOf("Vse") + artikli.map { it.kategorija }.distinct().sorted()
    }

    // Med ogledom artikla lahko prodajalec umakne zadnji izdelek v kategoriji.
    val izbranaKategorija = if (kategorija in kategorije) kategorija else "Vse"
    val filtriraniArtikli = remember(artikli, izbranaKategorija) {
        if (izbranaKategorija == "Vse") artikli
        else artikli.filter { it.kategorija == izbranaKategorija }
    }

    Column(modifier = Modifier.fillMaxSize()) {
        LazyRow(
            contentPadding = PaddingValues(horizontal = 16.dp, vertical = 8.dp),
            horizontalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            items(kategorije) { moznost ->
                FilterChip(
                    selected = izbranaKategorija == moznost,
                    onClick = { kategorija = moznost },
                    label = { Text(moznost) }
                )
            }
        }

        LazyColumn(
            contentPadding = PaddingValues(start = 16.dp, top = 16.dp, end = 16.dp, bottom = 84.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
            modifier = Modifier.fillMaxSize()
        ) {
            items(filtriraniArtikli, key = { it.id_artikla }) { artikel ->
                ArtikelCard(
                    artikel = artikel,
                    onClick = { onArtikelClick(artikel.id_artikla) }
                )
            }
        }
    }
}

@Composable
private fun ArtikelCard(
    artikel: Artikel,
    onClick: () -> Unit
) {
    Card(
        modifier = Modifier
            .fillMaxWidth()
            .clickable(onClick = onClick),
        elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
    ) {
        Row(
            modifier = Modifier
                .fillMaxWidth()
                .padding(16.dp),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Column(modifier = Modifier.weight(1f)) {
                Text(
                    text = artikel.naziv,
                    style = MaterialTheme.typography.titleMedium,
                    fontWeight = FontWeight.SemiBold
                )
                Spacer(modifier = Modifier.height(4.dp))
                Text(
                    text = artikel.kategorija,
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant
                )
            }
            Spacer(modifier = Modifier.width(12.dp))
            Text(
                text = evri(artikel.cena),
                style = MaterialTheme.typography.titleMedium,
                fontWeight = FontWeight.Bold,
                color = MaterialTheme.colorScheme.primary
            )
        }
    }
}
