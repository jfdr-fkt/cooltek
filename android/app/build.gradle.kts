import java.util.Properties

plugins {
    id("com.android.application")
}

// Firebase settings (google-services.json, from the Firebase console). Without the file the app
// still builds and opens the site, but job alarms cannot reach it.
if (file("google-services.json").exists()) {
    apply(plugin = "com.google.gms.google-services")
} else {
    logger.warn("google-services.json is missing: this build cannot receive job alarms.")
}

/** Reads an optional, git-ignored properties file next to settings.gradle.kts. */
fun localFile(name: String): Properties = Properties().apply {
    val file = rootProject.file(name)
    if (file.exists()) {
        file.inputStream().use { load(it) }
    }
}

val local = localFile("local.properties")
val signing = localFile("keystore.properties")

// The website the app opens. Release builds always use the live site; a debug build can point at
// a computer on the same network instead (cooltek.siteUrl in local.properties).
val liveSite = "https://cooltek.onrender.com"

android {
    namespace = "com.cooltek.staff"
    compileSdk = 37

    defaultConfig {
        applicationId = "com.cooltek.staff"
        minSdk = 26
        targetSdk = 37
        versionCode = 1
        versionName = "1.0"
    }

    buildFeatures {
        buildConfig = true
    }

    signingConfigs {
        create("release") {
            if (signing.getProperty("storeFile") != null) {
                storeFile = rootProject.file(signing.getProperty("storeFile"))
                storePassword = signing.getProperty("storePassword")
                keyAlias = signing.getProperty("keyAlias")
                keyPassword = signing.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        debug {
            buildConfigField("String", "SITE_URL", "\"${local.getProperty("cooltek.siteUrl", liveSite)}\"")
        }
        release {
            buildConfigField("String", "SITE_URL", "\"$liveSite\"")
            isMinifyEnabled = false
            if (signing.getProperty("storeFile") != null) {
                signingConfig = signingConfigs.getByName("release")
            }
        }
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
}

dependencies {
    // Push messages only: no Firebase Analytics or any other tracking.
    implementation(platform("com.google.firebase:firebase-bom:35.3.0"))
    implementation("com.google.firebase:firebase-messaging")

    implementation("androidx.core:core:1.19.1")
    implementation("androidx.activity:activity:1.13.0")
    implementation("androidx.fragment:fragment:1.9.1")
    implementation("androidx.webkit:webkit:1.18.0")
}

// Show every use of an outdated Android API by name, so none slips in unnoticed.
tasks.withType<JavaCompile>().configureEach {
    options.compilerArgs.addAll(listOf("-Xlint:deprecation", "-Xlint:unchecked"))
}
