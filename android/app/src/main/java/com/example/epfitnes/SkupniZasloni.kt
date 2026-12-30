package com.example.epfitnes

import androidx.compose.foundation.layout.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.CancellationException
import retrofit2.HttpException

fun evri(cena: String) = "${cena.replace('.', ',')} €"

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ZaslonZNaslovom(naslov: String, nazaj: () -> Unit, vsebina: @Composable () -> Unit) {
    Scaffold(topBar = {
        TopAppBar(
            title = { Text(naslov) },
            navigationIcon = { TextButton(onClick = nazaj) { Text("Nazaj") } }
        )
    }) { odmiki ->
        Box(Modifier.fillMaxSize().padding(odmiki)) { vsebina() }
    }
}

@Composable
fun ObvestiloSPonovitvijo(sporocilo: String, ponovi: () -> Unit) {
    Column(Modifier.padding(20.dp), horizontalAlignment = Alignment.CenterHorizontally) {
        Text(sporocilo, color = MaterialTheme.colorScheme.error)
        TextButton(onClick = ponovi) { Text("Poskusi znova") }
    }
}

@Composable
fun <T : Any> NaloziPodatke(
    privzetaNapaka: String,
    nalozi: suspend () -> T,
    obZavrnitvi: (() -> Unit)? = null,
    prikazi: @Composable (T) -> Unit
) {
    var poskus by remember { mutableIntStateOf(0) }
    var podatki by remember(poskus) { mutableStateOf<T?>(null) }
    var napaka by remember(poskus) { mutableStateOf<String?>(null) }

    LaunchedEffect(poskus) {
        try {
            podatki = checkNotNull(nalozi())
        } catch (e: CancellationException) {
            throw e
        } catch (e: Exception) {
            if (e is HttpException && e.code() == 401 && obZavrnitvi != null) {
                obZavrnitvi()
            } else {
                napaka = sporociloNapake(e, privzetaNapaka)
            }
        }
    }

    val rezultat = podatki
    val sporocilo = napaka
    if (rezultat != null) {
        prikazi(rezultat)
    } else {
        Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
            if (sporocilo != null) ObvestiloSPonovitvijo(sporocilo) { poskus++ }
            else CircularProgressIndicator()
        }
    }
}
