-- Eenmalig, als Entra-beheerder van de SQL-server, in de database grovia-beheer.
-- Geeft de managed identity van de app toegang (geen wachtwoord).
IF NOT EXISTS (SELECT 1 FROM sys.database_principals WHERE name = 'grovia-beheer-app')
    CREATE USER [grovia-beheer-app] FROM EXTERNAL PROVIDER;
ALTER ROLE db_datareader ADD MEMBER [grovia-beheer-app];
ALTER ROLE db_datawriter ADD MEMBER [grovia-beheer-app];
ALTER ROLE db_ddladmin ADD MEMBER [grovia-beheer-app];
