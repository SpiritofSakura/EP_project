package com.example.epfitnes

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.launch

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun PrijavaScreen(
    onPrijavaUspeh: (Uporabnik) -> Unit,
    onNazaj: () -> Unit,
    modifier: Modifier = Modifier
) {
    var email by remember { mutableStateOf("") }
    var geslo by remember { mutableStateOf("") }
    var prikaziGeslo by remember { mutableStateOf(false) }
    var nalaganje by remember { mutableStateOf(false) }
    var napaka by remember { mutableStateOf<String?>(null) }

    val scope = rememberCoroutineScope()

    fun oddajPrijavo() {
        val cistiEmail = email.trim()
        if (cistiEmail.isEmpty() || geslo.isEmpty()) {
            napaka = "Vnesite e-poštni naslov in geslo."
            return
        }

        scope.launch {
            nalaganje = true
            napaka = null
            try {
                val odgovor = ApiClient.api.prijava(PrijavaRequest(cistiEmail, geslo))
                val telo = odgovor.body()
                if (odgovor.isSuccessful && telo?.ok == true && telo.uporabnik != null) {
                    onPrijavaUspeh(telo.uporabnik)
                } else {
                    napaka = telo?.napaka ?: ApiClient.parseError(
                        odgovor.errorBody()?.string(),
                        "Prijava ni uspela."
                    )
                }
            } catch (e: Exception) {
                napaka = "Napaka pri povezavi: ${e.localizedMessage ?: "Preveri povezavo."}"
            } finally {
                nalaganje = false
            }
        }
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text("Prijava stranke") },
                navigationIcon = {
                    TextButton(onClick = onNazaj, enabled = !nalaganje) {
                        Text("Nazaj")
                    }
                }
            )
        },
        modifier = modifier
    ) { innerPadding ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(innerPadding)
                .padding(24.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            OutlinedTextField(
                value = email,
                onValueChange = { email = it },
                label = { Text("E-poštni naslov") },
                singleLine = true,
                enabled = !nalaganje,
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email),
                modifier = Modifier.fillMaxWidth()
            )

            OutlinedTextField(
                value = geslo,
                onValueChange = { geslo = it },
                label = { Text("Geslo") },
                singleLine = true,
                enabled = !nalaganje,
                visualTransformation = if (prikaziGeslo) {
                    VisualTransformation.None
                } else {
                    PasswordVisualTransformation()
                },
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password),
                modifier = Modifier.fillMaxWidth()
            )

            Row(verticalAlignment = Alignment.CenterVertically) {
                Checkbox(
                    checked = prikaziGeslo,
                    onCheckedChange = { prikaziGeslo = it },
                    enabled = !nalaganje
                )
                Text("Prikaži geslo")
            }

            if (napaka != null) {
                Text(
                    text = napaka!!,
                    color = MaterialTheme.colorScheme.error,
                    style = MaterialTheme.typography.bodyMedium
                )
            }

            Button(
                onClick = { oddajPrijavo() },
                enabled = !nalaganje,
                modifier = Modifier.fillMaxWidth()
            ) {
                if (nalaganje) {
                    CircularProgressIndicator(
                        modifier = Modifier.size(18.dp),
                        strokeWidth = 2.dp
                    )
                    Spacer(modifier = Modifier.width(8.dp))
                }
                Text("Prijava")
            }
        }
    }
}
