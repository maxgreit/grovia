// Beheerapp Grovia (ADR-024): alles in één resourcegroep.
// Eerst met metApp = false (register en database), dan het image bouwen,
// daarna met metApp = true en het image uit het register.
targetScope = 'resourceGroup'

@description('Azure-regio.')
param locatie string = 'westeurope'

@description('Regio van de SQL-server; mag afwijken als een regio geen nieuwe SQL-servers aanneemt.')
param sqlLocatie string = locatie

@description('Voorvoegsel voor de namen van de resources.')
param naam string = 'grovia-beheer'

@description('Entra-beheerder van de SQL-server: e-mailadres of UPN.')
param sqlBeheerderLogin string

@description('Object-ID van die beheerder in Entra.')
param sqlBeheerderObjectId string

@description('Container App aanmaken of bijwerken (pas als er een image in het register staat).')
param metApp bool = false

@description('Volledig image, bijv. <register>.azurecr.io/beheerapp:<sha>.')
param image string = ''

@description('Gedeelde sleutel voor /api/intern/* (de Azure Functions). Zelfde waarde in beide fases.')
@secure()
@minLength(32)
param internSleutel string

@description('Eigen sleutel voor WordPress op /api/intern/wordpress (GRO-132). Leeg = geen WordPress-koppeling.')
@secure()
param wordpressSleutel string = ''

@description('Sleutel van test.grovia.nl (GRO-144): wat daarmee binnenkomt, krijgt de testvlag. Leeg = test is losgekoppeld.')
@secure()
param wordpressTestSleutel string = ''

@description('Staat de ingebouwde login (Entra External ID) aan? Pas dan vertrouwt de app de login-header (GRO-118).')
param loginActief bool = false

@description('Eigen domein, bijv. intern.grovia.nl (leeg = alleen het standaardadres). DNS: CNAME en TXT asuid.<naam>.')
param eigenDomein string = ''

@description('ID van het beheerde certificaat voor het eigen domein (na de eerste koppeling, zie README).')
param eigenDomeinCertificaatId string = ''

@description('Externe tenant (External ID): tenant-ID.')
param loginTenantId string = ''

@description('App-registratie "Grovia beheerapp" in de externe tenant: client-ID.')
param loginClientId string = ''

@description('Client secret van die app-registratie.')
@secure()
param loginClientSecret string = ''

@description('Object-ID van de service principal van GitHub Actions; krijgt AcrPush. Leeg = overslaan.')
param uitrolPrincipalId string = ''

@description('Uur (0-23, Amsterdamse tijd) vanaf wanneer één replica warm blijft; -1 = altijd naar 0 schalen.')
param wakkerVan int = -1

@description('Uur (0-23) tot wanneer die replica warm blijft.')
param wakkerTot int = 22

@description('E-mailadressen (komma-gescheiden) die onderdelen in voorproef zien, zoals het Ixly-overzicht (GRO-128).')
param voorproefGebruikers string = ''

@description('E-mailadressen (komma-gescheiden) die uren boeken, onderdelen bijwerken en facturen registreren (GRO-130).')
param projectBeheer string = ''

var achtervoegsel = uniqueString(resourceGroup().id)
var tags = { project: 'grovia-beheerapp', adr: 'ADR-024' }

// --- Logging ---
resource logboek 'Microsoft.OperationalInsights/workspaces@2023-09-01' = {
  name: '${naam}-log'
  location: locatie
  tags: tags
  properties: {
    sku: { name: 'PerGB2018' }
    retentionInDays: 30
  }
}

// --- Containerregister (Basic) ---
resource register 'Microsoft.ContainerRegistry/registries@2023-07-01' = {
  name: take('groviabeheer${achtervoegsel}', 50)
  location: locatie
  tags: tags
  sku: { name: 'Basic' }
  properties: { adminUserEnabled: false }
}

// --- Identiteit van de app: haalt images op en meldt zich aan bij de database ---
resource identiteit 'Microsoft.ManagedIdentity/userAssignedIdentities@2023-01-31' = {
  name: '${naam}-app'
  location: locatie
  tags: tags
}

var acrPullRol = subscriptionResourceId('Microsoft.Authorization/roleDefinitions', '7f951dda-4ed3-4680-a7ca-43fe172d538d')
var acrPushRol = subscriptionResourceId('Microsoft.Authorization/roleDefinitions', '8311e382-0749-4cb8-b61a-304f252e45ec')

resource acrPull 'Microsoft.Authorization/roleAssignments@2022-04-01' = {
  name: guid(register.id, identiteit.id, 'AcrPull')
  scope: register
  properties: {
    roleDefinitionId: acrPullRol
    principalId: identiteit.properties.principalId
    principalType: 'ServicePrincipal'
  }
}

resource acrPush 'Microsoft.Authorization/roleAssignments@2022-04-01' = if (!empty(uitrolPrincipalId)) {
  name: guid(register.id, uitrolPrincipalId, 'AcrPush')
  scope: register
  properties: {
    roleDefinitionId: acrPushRol
    principalId: uitrolPrincipalId
    principalType: 'ServicePrincipal'
  }
}

// --- Database: Azure SQL Basic, alleen Entra-authenticatie ---
resource sqlServer 'Microsoft.Sql/servers@2023-08-01-preview' = {
  // De regio zit in de naam: Azure houdt een servernaam na een mislukte poging nog even vast aan zijn regio.
  name: '${naam}-sql-${uniqueString(resourceGroup().id, sqlLocatie)}'
  location: sqlLocatie
  tags: tags
  properties: {
    minimalTlsVersion: '1.2'
    publicNetworkAccess: 'Enabled'
    administrators: {
      administratorType: 'ActiveDirectory'
      azureADOnlyAuthentication: true
      login: sqlBeheerderLogin
      sid: sqlBeheerderObjectId
      tenantId: subscription().tenantId
      principalType: 'User'
    }
  }
}

// Alleen verkeer vanuit Azure (de Container App); geen open toegang van buiten.
resource sqlAzureToegang 'Microsoft.Sql/servers/firewallRules@2023-08-01-preview' = {
  parent: sqlServer
  name: 'AllowAllWindowsAzureIps'
  properties: { startIpAddress: '0.0.0.0', endIpAddress: '0.0.0.0' }
}

resource database 'Microsoft.Sql/servers/databases@2023-08-01-preview' = {
  parent: sqlServer
  name: naam
  location: sqlLocatie
  tags: tags
  sku: { name: 'Basic', tier: 'Basic' }
  properties: { maxSizeBytes: 2147483648 }
}

// --- Container Apps ---
resource omgeving 'Microsoft.App/managedEnvironments@2024-03-01' = {
  name: '${naam}-omgeving'
  location: locatie
  tags: tags
  properties: {
    appLogsConfiguration: {
      destination: 'log-analytics'
      logAnalyticsConfiguration: {
        customerId: logboek.properties.customerId
        sharedKey: logboek.listKeys().primarySharedKey
      }
    }
  }
}

resource app 'Microsoft.App/containerApps@2024-03-01' = if (metApp) {
  name: naam
  location: locatie
  tags: tags
  identity: {
    type: 'UserAssigned'
    userAssignedIdentities: { '${identiteit.id}': {} }
  }
  dependsOn: [ acrPull ]
  properties: {
    managedEnvironmentId: omgeving.id
    configuration: {
      activeRevisionsMode: 'Single'
      ingress: {
        external: true
        targetPort: 8000
        transport: 'auto'
        allowInsecure: false
        customDomains: empty(eigenDomein) ? [] : [
          {
            name: eigenDomein
            bindingType: empty(eigenDomeinCertificaatId) ? 'Disabled' : 'SniEnabled'
            certificateId: empty(eigenDomeinCertificaatId) ? null : eigenDomeinCertificaatId
          }
        ]
      }
      registries: [ { server: register.properties.loginServer, identity: identiteit.id } ]
      secrets: concat(
        [ { name: 'grovia-intern-sleutel', value: internSleutel } ],
        empty(wordpressSleutel) ? [] : [ { name: 'grovia-wordpress-sleutel', value: wordpressSleutel } ],
        empty(wordpressTestSleutel) ? [] : [ { name: 'grovia-wordpress-test-sleutel', value: wordpressTestSleutel } ],
        loginActief ? [ { name: 'microsoft-provider-authentication-secret', value: loginClientSecret } ] : []
      )
    }
    template: {
      containers: [
        {
          name: 'beheerapp'
          image: image
          resources: { cpu: json('0.25'), memory: '0.5Gi' }
          env: concat([
            { name: 'GROVIA_OMGEVING', value: 'productie' }
            { name: 'GROVIA_SQL_SERVER', value: sqlServer.properties.fullyQualifiedDomainName }
            { name: 'GROVIA_SQL_DATABASE', value: database.name }
            { name: 'GROVIA_SQL_IDENTITEIT_CLIENT_ID', value: identiteit.properties.clientId }
            { name: 'GROVIA_INTERN_SLEUTEL', secretRef: 'grovia-intern-sleutel' }
            { name: 'GROVIA_LOGIN_ACTIEF', value: string(loginActief) }
            { name: 'GROVIA_VOORPROEF_GEBRUIKERS', value: voorproefGebruikers }
            { name: 'GROVIA_PROJECTBEHEER', value: projectBeheer }
          ], empty(wordpressSleutel) ? [] : [ { name: 'GROVIA_WORDPRESS_SLEUTEL', secretRef: 'grovia-wordpress-sleutel' } ],
          empty(wordpressTestSleutel) ? [] : [ { name: 'GROVIA_WORDPRESS_TEST_SLEUTEL', secretRef: 'grovia-wordpress-test-sleutel' } ])
          probes: [
            {
              type: 'Liveness'
              // Zonder database: een trage database mag geen herstart veroorzaken.
              httpGet: { path: '/api/leeft', port: 8000 }
              initialDelaySeconds: 20
              periodSeconds: 30
              timeoutSeconds: 5
            }
          ]
        }
      ]
      // Eén replica: migraties draaien bij het starten en hebben geen vergrendeling.
      // Overdag (wakkerVan-wakkerTot, Amsterdamse tijd) houdt een cron-regel één replica warm,
      // zodat een kopie van de Functions geen koude start treft. Een eigen regel vervangt de
      // standaard HTTP-regel, dus die staat er expliciet bij: 's nachts start een verzoek de app.
      scale: {
        minReplicas: 0
        maxReplicas: 1
        rules: concat(
          [
            { name: 'http', http: { metadata: { concurrentRequests: '10' } } }
          ],
          wakkerVan < 0 ? [] : [
            {
              name: 'overdag-warm'
              custom: {
                type: 'cron'
                metadata: {
                  timezone: 'Europe/Amsterdam'
                  start: '0 ${wakkerVan} * * *'
                  end: '0 ${wakkerTot} * * *'
                  desiredReplicas: '1'
                }
              }
            }
          ]
        )
      }
    }
  }
}

// --- Ingebouwde login: Entra External ID (GRO-118) ---
// Alles achter de login, behalve de health-checks en de machine-aanroepen van de Functions.
resource login 'Microsoft.App/containerApps/authConfigs@2024-03-01' = if (metApp && loginActief) {
  parent: app
  name: 'current'
  properties: {
    platform: { enabled: true }
    globalValidation: {
      unauthenticatedClientAction: 'RedirectToLoginPage'
      redirectToProvider: 'azureactivedirectory'
      excludedPaths: [ '/api/health', '/api/leeft', '/api/intern', '/api/intern/*' ]
    }
    httpSettings: { requireHttps: true }
    identityProviders: {
      azureActiveDirectory: {
        enabled: true
        registration: {
          clientId: loginClientId
          clientSecretSettingName: 'microsoft-provider-authentication-secret'
          // De issuer van een externe tenant heeft het tenant-ID als subdomein, niet de tenantnaam.
          openIdIssuer: 'https://${loginTenantId}.ciamlogin.com/${loginTenantId}/v2.0'
        }
        login: { loginParameters: [ 'scope=openid profile email offline_access' ] }
        validation: { allowedAudiences: [ loginClientId ] }
      }
    }
  }
}

output registerServer string = register.properties.loginServer
output registerNaam string = register.name
output sqlServer string = sqlServer.properties.fullyQualifiedDomainName
output database string = database.name
output identiteitNaam string = identiteit.name
output identiteitClientId string = identiteit.properties.clientId
output appAdres string = metApp ? app!.properties.configuration.ingress.fqdn : ''
