package com.example.epfitnes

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
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.launch

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ArtikliScreen(
    onArtikelClick: (Long) -> Unit,
    onNakupiClick: () -> Unit,
    modifier: Modifier = Modifier
) {
    var artikli by remember { mutableStateOf<List<Artikel>>(emptyList()) }
    var izbranaKategorija by rememberSaveable { mutableStateOf("Vse") }
    var nalaganje by remember { mutableStateOf(true) }
    var napaka by remember { mutableStateOf<String?>(null) }

    val scope = rememberCoroutineScope()

    fun naloziArtikle() {
        scope.launch {
            nalaganje = true
            napaka = null
            try {
                artikli = ApiClient.api.getArtikli().artikli
            } catch (e: kotlinx.coroutines.CancellationException) {
                throw e
            } catch (e: Exception) {
                android.util.Log.w("Katalog", "Branje kataloga ni uspelo", e)
                napaka = sporociloNapake(e, "Artiklov ni mogoče naložiti.")
            } finally {
                nalaganje = false
            }
        }
    }

    LaunchedEffect(Unit) {
        naloziArtikle()
    }

    val kategorije = remember(artikli) {
        listOf("Vse") + artikli.map { it.kategorija }.distinct().sorted()
    }

    val filtriraniArtikli = remember(artikli, izbranaKategorija) {
        if (izbranaKategorija == "Vse") artikli
        else artikli.filter { it.kategorija == izbranaKategorija }
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text("EP Fitnes – Katalog") },
                actions = { TextButton(onClick = onNakupiClick) { Text("Moji nakupi") } }
            )
        },
        modifier = modifier
    ) { innerPadding ->
        Box(
            modifier = Modifier
                .fillMaxSize()
                .padding(innerPadding)
        ) {
            when {
                nalaganje -> {
                    CircularProgressIndicator(modifier = Modifier.align(Alignment.Center))
                }

                napaka != null -> {
                    Column(
                        modifier = Modifier
                            .align(Alignment.Center)
                            .padding(24.dp),
                        horizontalAlignment = Alignment.CenterHorizontally
                    ) {
                        Text(text = napaka!!, color = MaterialTheme.colorScheme.error)
                        Spacer(modifier = Modifier.height(12.dp))
                        Button(onClick = { naloziArtikle() }) {
                            Text("Poskusi znova")
                        }
                    }
                }

                artikli.isEmpty() -> {
                    Text(
                        text = "Trenutno ni aktivnih artiklov.",
                        modifier = Modifier.align(Alignment.Center)
                    )
                }

                else -> {
                    Column(modifier = Modifier.fillMaxSize()) {
                        LazyRow(
                            contentPadding = PaddingValues(horizontal = 16.dp, vertical = 8.dp),
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            items(kategorije) { kategorija ->
                                FilterChip(
                                    selected = izbranaKategorija == kategorija,
                                    onClick = { izbranaKategorija = kategorija },
                                    label = { Text(kategorija) }
                                )
                            }
                        }

                        LazyColumn(
                            contentPadding = PaddingValues(16.dp),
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
                text = "${artikel.cena} €",
                style = MaterialTheme.typography.titleMedium,
                fontWeight = FontWeight.Bold,
                color = MaterialTheme.colorScheme.primary
            )
        }
    }
}
