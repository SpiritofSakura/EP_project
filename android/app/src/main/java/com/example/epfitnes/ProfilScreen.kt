package com.example.epfitnes

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.launch

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ProfilScreen(
    onProfilPosodobljen: (Uporabnik) -> Unit,
    onNazaj: () -> Unit,
    modifier: Modifier = Modifier
) {
    var nalaganje by remember { mutableStateOf(true) }
    var napakaNalaganja by remember { mutableStateOf<String?>(null) }

    var ime by remember { mutableStateOf("") }
    var priimek by remember { mutableStateOf("") }
    var email by remember { mutableStateOf("") }
    var ulica by remember { mutableStateOf("") }
    var hisnaStevilka by remember { mutableStateOf("") }
    var postnaStevilka by remember { mutableStateOf("") }
    var poste by remember { mutableStateOf<List<Posta>>(emptyList()) }
    var postaMenuOdprt by remember { mutableStateOf(false) }

    var shranjevanjeProfila by remember { mutableStateOf(false) }
    var napakaProfila by remember { mutableStateOf<String?>(null) }
    var uspehProfila by remember { mutableStateOf<String?>(null) }

    var trenutnoGeslo by remember { mutableStateOf("") }
    var novoGeslo by remember { mutableStateOf("") }
    var potrdiGeslo by remember { mutableStateOf("") }
    var prikaziGesla by remember { mutableStateOf(false) }
    var shranjevanjeGesla by remember { mutableStateOf(false) }
    var napakaGesla by remember { mutableStateOf<String?>(null) }
    var uspehGesla by remember { mutableStateOf<String?>(null) }

    val scope = rememberCoroutineScope()

    fun naloziProfil() {
        scope.launch {
            nalaganje = true
            napakaNalaganja = null
            try {
                val odgovor = ApiClient.api.getProfil()
                val telo = odgovor.body()
                if (odgovor.isSuccessful && telo?.ok == true && telo.profil != null) {
                    val p = telo.profil
                    ime = p.ime
                    priimek = p.priimek
                    email = p.email
                    ulica = p.ulica
                    hisnaStevilka = p.hisna_stevilka
                    postnaStevilka = p.postna_stevilka
                    poste = telo.poste
                } else {
                    napakaNalaganja = telo?.napaka ?: ApiClient.parseError(
                        odgovor.errorBody()?.string(),
                        "Profila ni bilo mogoče naložiti."
                    )
                }
            } catch (e: Exception) {
                napakaNalaganja = "Napaka pri povezavi: ${e.localizedMessage ?: "Preveri povezavo."}"
            } finally {
                nalaganje = false
            }
        }
    }

    LaunchedEffect(Unit) {
        naloziProfil()
    }

    fun shraniProfil() {
        scope.launch {
            shranjevanjeProfila = true
            napakaProfila = null
            uspehProfila = null
            try {
                val odgovor = ApiClient.api.posodobiProfil(
                    ProfilUpdateRequest(
                        ime = ime.trim(),
                        priimek = priimek.trim(),
                        email = email.trim(),
                        ulica = ulica.trim(),
                        hisna_stevilka = hisnaStevilka.trim(),
                        postna_stevilka = postnaStevilka.trim()
                    )
                )
                val telo = odgovor.body()
                if (odgovor.isSuccessful && telo?.ok == true) {
                    uspehProfila = telo.sporocilo ?: "Profil je bil uspešno posodobljen."
                    telo.uporabnik?.let { onProfilPosodobljen(it) }
                } else {
                    napakaProfila = telo?.napaka ?: ApiClient.parseError(
                        odgovor.errorBody()?.string(),
                        "Profila ni bilo mogoče posodobiti."
                    )
                }
            } catch (e: Exception) {
                napakaProfila = "Napaka pri povezavi: ${e.localizedMessage ?: "Preveri povezavo."}"
            } finally {
                shranjevanjeProfila = false
            }
        }
    }

    fun spremeniGeslo() {
        scope.launch {
            shranjevanjeGesla = true
            napakaGesla = null
            uspehGesla = null
            try {
                val odgovor = ApiClient.api.spremeniGeslo(
                    GesloRequest(
                        trenutno_geslo = trenutnoGeslo,
                        novo_geslo = novoGeslo,
                        potrdi_geslo = potrdiGeslo
                    )
                )
                val telo = odgovor.body()
                if (odgovor.isSuccessful && telo?.ok == true) {
                    uspehGesla = telo.sporocilo ?: "Geslo je bilo uspešno spremenjeno."
                    trenutnoGeslo = ""
                    novoGeslo = ""
                    potrdiGeslo = ""
                } else {
                    napakaGesla = telo?.napaka ?: ApiClient.parseError(
                        odgovor.errorBody()?.string(),
                        "Gesla ni bilo mogoče spremeniti."
                    )
                }
            } catch (e: Exception) {
                napakaGesla = "Napaka pri povezavi: ${e.localizedMessage ?: "Preveri povezavo."}"
            } finally {
                shranjevanjeGesla = false
            }
        }
    }

    val izbranaPostaOznaka = remember(postnaStevilka, poste) {
        val najdena = poste.firstOrNull { it.postna_stevilka == postnaStevilka }
        when {
            najdena != null -> "${najdena.postna_stevilka} ${najdena.naziv}"
            postnaStevilka.isNotBlank() -> postnaStevilka
            else -> "Izberite pošto"
        }
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text("Moj profil") },
                navigationIcon = {
                    TextButton(onClick = onNazaj) {
                        Text("Nazaj")
                    }
                }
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

                napakaNalaganja != null -> {
                    Column(
                        modifier = Modifier
                            .align(Alignment.Center)
                            .padding(24.dp),
                        horizontalAlignment = Alignment.CenterHorizontally
                    ) {
                        Text(text = napakaNalaganja!!, color = MaterialTheme.colorScheme.error)
                        Spacer(modifier = Modifier.height(12.dp))
                        Button(onClick = { naloziProfil() }) {
                            Text("Poskusi znova")
                        }
                    }
                }

                else -> {
                    Column(
                        modifier = Modifier
                            .fillMaxSize()
                            .verticalScroll(rememberScrollState())
                            .padding(16.dp),
                        verticalArrangement = Arrangement.spacedBy(16.dp)
                    ) {
                        Card(
                            modifier = Modifier.fillMaxWidth(),
                            elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
                        ) {
                            Column(
                                modifier = Modifier.padding(16.dp),
                                verticalArrangement = Arrangement.spacedBy(10.dp)
                            ) {
                                Text(
                                    text = "Osebni podatki in naslov",
                                    style = MaterialTheme.typography.titleMedium,
                                    fontWeight = FontWeight.SemiBold
                                )

                                OutlinedTextField(
                                    value = ime,
                                    onValueChange = { ime = it },
                                    label = { Text("Ime") },
                                    singleLine = true,
                                    enabled = !shranjevanjeProfila,
                                    modifier = Modifier.fillMaxWidth()
                                )

                                OutlinedTextField(
                                    value = priimek,
                                    onValueChange = { priimek = it },
                                    label = { Text("Priimek") },
                                    singleLine = true,
                                    enabled = !shranjevanjeProfila,
                                    modifier = Modifier.fillMaxWidth()
                                )

                                OutlinedTextField(
                                    value = email,
                                    onValueChange = { email = it },
                                    label = { Text("E-poštni naslov") },
                                    singleLine = true,
                                    enabled = !shranjevanjeProfila,
                                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email),
                                    modifier = Modifier.fillMaxWidth()
                                )

                                OutlinedTextField(
                                    value = ulica,
                                    onValueChange = { ulica = it },
                                    label = { Text("Ulica") },
                                    singleLine = true,
                                    enabled = !shranjevanjeProfila,
                                    modifier = Modifier.fillMaxWidth()
                                )

                                OutlinedTextField(
                                    value = hisnaStevilka,
                                    onValueChange = { hisnaStevilka = it },
                                    label = { Text("Hišna številka") },
                                    singleLine = true,
                                    enabled = !shranjevanjeProfila,
                                    modifier = Modifier.fillMaxWidth()
                                )

                                Box(modifier = Modifier.fillMaxWidth()) {
                                    OutlinedButton(
                                        onClick = { postaMenuOdprt = true },
                                        enabled = !shranjevanjeProfila && poste.isNotEmpty(),
                                        modifier = Modifier.fillMaxWidth()
                                    ) {
                                        Text("Pošta: $izbranaPostaOznaka")
                                    }

                                    DropdownMenu(
                                        expanded = postaMenuOdprt,
                                        onDismissRequest = { postaMenuOdprt = false }
                                    ) {
                                        poste.forEach { posta ->
                                            DropdownMenuItem(
                                                text = { Text("${posta.postna_stevilka} ${posta.naziv}") },
                                                onClick = {
                                                    postnaStevilka = posta.postna_stevilka
                                                    postaMenuOdprt = false
                                                }
                                            )
                                        }
                                    }
                                }

                                if (napakaProfila != null) {
                                    Text(
                                        text = napakaProfila!!,
                                        color = MaterialTheme.colorScheme.error,
                                        style = MaterialTheme.typography.bodyMedium
                                    )
                                }

                                if (uspehProfila != null) {
                                    Text(
                                        text = uspehProfila!!,
                                        color = MaterialTheme.colorScheme.primary,
                                        style = MaterialTheme.typography.bodyMedium
                                    )
                                }

                                Button(
                                    onClick = { shraniProfil() },
                                    enabled = !shranjevanjeProfila,
                                    modifier = Modifier.fillMaxWidth()
                                ) {
                                    if (shranjevanjeProfila) {
                                        CircularProgressIndicator(
                                            modifier = Modifier.size(18.dp),
                                            strokeWidth = 2.dp
                                        )
                                        Spacer(modifier = Modifier.width(8.dp))
                                    }
                                    Text("Shrani spremembe")
                                }
                            }
                        }

                        Card(
                            modifier = Modifier.fillMaxWidth(),
                            elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
                        ) {
                            Column(
                                modifier = Modifier.padding(16.dp),
                                verticalArrangement = Arrangement.spacedBy(10.dp)
                            ) {
                                Text(
                                    text = "Sprememba gesla",
                                    style = MaterialTheme.typography.titleMedium,
                                    fontWeight = FontWeight.SemiBold
                                )

                                val pwVisual = if (prikaziGesla) {
                                    VisualTransformation.None
                                } else {
                                    PasswordVisualTransformation()
                                }

                                OutlinedTextField(
                                    value = trenutnoGeslo,
                                    onValueChange = { trenutnoGeslo = it },
                                    label = { Text("Trenutno geslo") },
                                    singleLine = true,
                                    enabled = !shranjevanjeGesla,
                                    visualTransformation = pwVisual,
                                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password),
                                    modifier = Modifier.fillMaxWidth()
                                )

                                OutlinedTextField(
                                    value = novoGeslo,
                                    onValueChange = { novoGeslo = it },
                                    label = { Text("Novo geslo (vsaj 8 znakov)") },
                                    singleLine = true,
                                    enabled = !shranjevanjeGesla,
                                    visualTransformation = pwVisual,
                                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password),
                                    modifier = Modifier.fillMaxWidth()
                                )

                                OutlinedTextField(
                                    value = potrdiGeslo,
                                    onValueChange = { potrdiGeslo = it },
                                    label = { Text("Potrdi novo geslo") },
                                    singleLine = true,
                                    enabled = !shranjevanjeGesla,
                                    visualTransformation = pwVisual,
                                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password),
                                    modifier = Modifier.fillMaxWidth()
                                )

                                Row(verticalAlignment = Alignment.CenterVertically) {
                                    Checkbox(
                                        checked = prikaziGesla,
                                        onCheckedChange = { prikaziGesla = it },
                                        enabled = !shranjevanjeGesla
                                    )
                                    Text("Prikaži gesla")
                                }

                                if (napakaGesla != null) {
                                    Text(
                                        text = napakaGesla!!,
                                        color = MaterialTheme.colorScheme.error,
                                        style = MaterialTheme.typography.bodyMedium
                                    )
                                }

                                if (uspehGesla != null) {
                                    Text(
                                        text = uspehGesla!!,
                                        color = MaterialTheme.colorScheme.primary,
                                        style = MaterialTheme.typography.bodyMedium
                                    )
                                }

                                Button(
                                    onClick = { spremeniGeslo() },
                                    enabled = !shranjevanjeGesla,
                                    modifier = Modifier.fillMaxWidth()
                                ) {
                                    if (shranjevanjeGesla) {
                                        CircularProgressIndicator(
                                            modifier = Modifier.size(18.dp),
                                            strokeWidth = 2.dp
                                        )
                                        Spacer(modifier = Modifier.width(8.dp))
                                    }
                                    Text("Spremeni geslo")
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}
