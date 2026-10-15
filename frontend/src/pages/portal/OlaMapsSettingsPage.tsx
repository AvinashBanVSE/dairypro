import React, { useState, useEffect } from 'react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import {
  Save,
  RefreshCw,
  Eye,
  EyeOff,
  CheckCircle,
  AlertCircle,
  Info,
  ExternalLink,
  Loader2,
} from 'lucide-react';
import { systemSettingsService, SystemSetting } from '@/services/systemSettingsService';
import { useAuthStore } from '@/store/authStore';
import toast from 'react-hot-toast';

interface SettingsState {
  ola_maps_client_id: string;
  ola_maps_client_secret: string;
  ola_maps_api_key: string;
  ola_maps_enabled: boolean;
  ola_maps_auth_method: 'oauth2' | 'api_key';
  ola_maps_cache_minutes: number;
}

const OlaMapsSettingsPage: React.FC = () => {
  const { isPortalOwner } = useAuthStore();
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [testing, setTesting] = useState(false);
  const [showApiKey, setShowApiKey] = useState(false);
  const [showClientSecret, setShowClientSecret] = useState(false);
  const [testResult, setTestResult] = useState<{
    status: 'success' | 'error' | null;
    message: string;
  }>({ status: null, message: '' });
  const [testedMethod, setTestedMethod] = useState<'oauth2' | 'api_key' | null>(null);

  const [settings, setSettings] = useState<SettingsState>({
    ola_maps_client_id: '',
    ola_maps_client_secret: '',
    ola_maps_api_key: '',
    ola_maps_enabled: false,
    ola_maps_auth_method: 'oauth2',
    ola_maps_cache_minutes: 60,
  });

  const [originalSettings, setOriginalSettings] = useState<SettingsState>({
    ola_maps_client_id: '',
    ola_maps_client_secret: '',
    ola_maps_api_key: '',
    ola_maps_enabled: false,
    ola_maps_auth_method: 'oauth2',
    ola_maps_cache_minutes: 60,
  });

  const [settingsMetadata, setSettingsMetadata] = useState<Record<string, SystemSetting>>({});

  useEffect(() => {
    if (!isPortalOwner) {
      toast.error('Access denied: Portal Owner privileges required');
      setLoading(false);
      return;
    }
    loadSettings();
  }, [isPortalOwner]);

  const loadSettings = async () => {
    try {
      setLoading(true);
      const response = await systemSettingsService.getSettings('integrations');

      if (response.success && response.data) {
        const loadedSettings: SettingsState = {
          ola_maps_client_id: response.data.ola_maps_client_id?.value || '',
          ola_maps_client_secret: response.data.ola_maps_client_secret?.value || '',
          ola_maps_api_key: response.data.ola_maps_api_key?.value || '',
          ola_maps_enabled: response.data.ola_maps_enabled?.value || false,
          ola_maps_auth_method: (response.data.ola_maps_auth_method?.value || 'oauth2') as 'oauth2' | 'api_key',
          ola_maps_cache_minutes: response.data.ola_maps_cache_minutes?.value || 60,
        };

        setSettings(loadedSettings);
        setOriginalSettings(loadedSettings);
        setSettingsMetadata(response.data);

        // If the selected method has credentials, lock it (assume it was tested)
        if (loadedSettings.ola_maps_auth_method === 'oauth2' && loadedSettings.ola_maps_client_id && loadedSettings.ola_maps_client_secret) {
          setTestedMethod('oauth2');
        } else if (loadedSettings.ola_maps_auth_method === 'api_key' && loadedSettings.ola_maps_api_key) {
          setTestedMethod('api_key');
        } else {
          setTestedMethod(null);
        }
      }
    } catch (error: any) {
      console.error('Error loading settings:', error);
      toast.error(error?.response?.data?.message || 'Failed to load settings');
    } finally {
      setLoading(false);
    }
  };

  const handleChange = (key: keyof SettingsState, value: any) => {
    setSettings((prev) => ({
      ...prev,
      [key]: value,
    }));
    // Clear test result when any credential changes
    if (key === 'ola_maps_api_key' || key === 'ola_maps_client_id' || key === 'ola_maps_client_secret') {
      setTestResult({ status: null, message: '' });
    }
  };

  const handleSave = async () => {
    try {
      setSaving(true);

      const updates = Object.entries(settings)
        .filter(([key]) => {
          return settings[key as keyof SettingsState] !== originalSettings[key as keyof SettingsState];
        })
        .map(([key, value]) => ({
          key,
          value,
        }));

      if (updates.length === 0) {
        toast('No changes to save', { icon: 'ℹ️' });
        return;
      }

      const response = await systemSettingsService.bulkUpdateSettings({
        settings: updates,
      });

      if (response.success) {
        toast.success(response.message || 'Settings saved successfully');
        setOriginalSettings(settings);
        await loadSettings();
      } else {
        toast.error(response.message || 'Failed to save some settings');
      }
    } catch (error: any) {
      console.error('Error saving settings:', error);
      toast.error(error?.response?.data?.message || 'Failed to save settings');
    } finally {
      setSaving(false);
    }
  };

  const handleTestOAuth2 = async () => {
    if (!settings.ola_maps_client_id || !settings.ola_maps_client_secret) {
      toast.error('Please enter both Client ID and Client Secret');
      return;
    }

    try {
      setTesting(true);
      setTestResult({ status: null, message: '' });

      const response = await systemSettingsService.testOlaMapsConnection(
        '',
        settings.ola_maps_client_id,
        settings.ola_maps_client_secret
      );

      if (response.success) {
        setTestResult({
          status: 'success',
          message: 'OAuth 2.0 connection successful!',
        });
        setTestedMethod('oauth2');
        // Save the method to database
        await handleSave();
        toast.success('OAuth 2.0 connection test successful');
      } else {
        setTestResult({
          status: 'error',
          message: response.message || 'OAuth 2.0 connection test failed',
        });
        toast.error(response.message || 'OAuth 2.0 connection test failed');
      }
    } catch (error: any) {
      console.error('Error testing OAuth 2.0 connection:', error);
      setTestResult({
        status: 'error',
        message: 'Failed to test OAuth 2.0 connection',
      });
      toast.error('Failed to test OAuth 2.0 connection');
    } finally {
      setTesting(false);
    }
  };

  const handleTestApiKey = async () => {
    if (!settings.ola_maps_api_key) {
      toast.error('Please enter an API Key');
      return;
    }

    try {
      setTesting(true);
      setTestResult({ status: null, message: '' });

      const response = await systemSettingsService.testOlaMapsConnection(
        settings.ola_maps_api_key,
        '',
        ''
      );

      if (response.success) {
        setTestResult({
          status: 'success',
          message: 'API Key connection successful!',
        });
        setTestedMethod('api_key');
        // Save the method to database
        await handleSave();
        toast.success('API Key connection test successful');
      } else {
        setTestResult({
          status: 'error',
          message: response.message || 'API Key connection test failed',
        });
        toast.error(response.message || 'API Key connection test failed');
      }
    } catch (error: any) {
      const errorMessage =
        error?.response?.data?.message || 'Failed to test connection';
      setTestResult({
        status: 'error',
        message: errorMessage,
      });
      toast.error(errorMessage);
    } finally {
      setTesting(false);
    }
  };

  const handleReset = () => {
    setSettings(originalSettings);
    setTestResult({ status: null, message: '' });
    setTestedMethod(null);
  };

  const hasChanges = JSON.stringify(settings) !== JSON.stringify(originalSettings);

  if (!isPortalOwner) {
    return (
      <div className="flex items-center justify-center h-64">
        <div className="text-center">
          <AlertCircle className="w-12 h-12 text-red-500 mx-auto mb-4" />
          <h2 className="text-xl font-semibold text-gray-900 mb-2">Access Denied</h2>
          <p className="text-gray-600">Portal Owner privileges required to access this page.</p>
        </div>
      </div>
    );
  }

  if (loading) {
    return (
      <div className="flex justify-center items-center min-h-[400px]">
        <Loader2 className="h-8 w-8 animate-spin text-primary" />
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex justify-between items-center">
        <div>
          <h1 className="text-3xl font-bold tracking-tight">Ola Maps Configuration</h1>
          <p className="text-muted-foreground mt-2">
            Configure Ola Maps API credentials for route optimization and geocoding
          </p>
        </div>
        <Button
          variant="outline"
          onClick={loadSettings}
          disabled={loading || saving}
        >
          <RefreshCw className="h-4 w-4 mr-2" />
          Reload
        </Button>
      </div>

      <Card>
        <CardHeader>
          <div className="flex items-center gap-2">
            <CardTitle>Ola Maps Integration</CardTitle>
            <Badge variant="outline">Maps & Routes</Badge>
          </div>
          <CardDescription>
            Configure Ola Maps API credentials for route optimization and geocoding services.
            {settingsMetadata.ola_maps_api_key?.metadata?.docs_url && (
              <a
                href={settingsMetadata.ola_maps_api_key.metadata.docs_url}
                target="_blank"
                rel="noopener noreferrer"
                className="inline-flex items-center ml-2 text-primary hover:underline"
              >
                View Documentation
                <ExternalLink className="h-3 w-3 ml-1" />
              </a>
            )}
          </CardDescription>
        </CardHeader>
        <CardContent className="space-y-6">
          <div className="flex items-center justify-between space-x-2">
            <div className="space-y-0.5 flex-1">
              <Label htmlFor="ola-maps-enabled">Enable Ola Maps Integration</Label>
              <p className="text-sm text-muted-foreground">
                {settingsMetadata.ola_maps_enabled?.description}
              </p>
            </div>
            <input
              type="checkbox"
              id="ola-maps-enabled"
              checked={settings.ola_maps_enabled}
              onChange={(e) => handleChange('ola_maps_enabled', e.target.checked)}
              className="h-5 w-5"
            />
          </div>

          <div className="border-t pt-6" />

          <div className="bg-blue-50 border border-blue-200 rounded-lg p-4 mb-6">
            <h4 className="font-semibold text-blue-900 mb-2">Authentication Methods</h4>
            <p className="text-sm text-blue-800">Select ONE authentication method to use:</p>
            <ul className="text-sm text-blue-800 mt-2 ml-4 list-disc">
              <li><strong>OAuth 2.0:</strong> Client ID & Secret (recommended for production)</li>
              <li><strong>API Key:</strong> Simple API Key (for development)</li>
            </ul>
          </div>

          <div className="space-y-6">
            {/* OAuth 2.0 Method */}
            <div className="space-y-3 p-4 border rounded-lg" style={{ backgroundColor: settings.ola_maps_auth_method === 'oauth2' ? '#f0f9ff' : '#f9fafb' }}>
              <div className="flex items-center space-x-3">
                <input
                  type="radio"
                  id="auth-oauth2"
                  name="auth-method"
                  value="oauth2"
                  checked={settings.ola_maps_auth_method === 'oauth2'}
                  onChange={(e) => handleChange('ola_maps_auth_method', e.target.value as 'oauth2' | 'api_key')}
                  disabled={testedMethod !== null && testedMethod !== 'oauth2'}
                  className="h-5 w-5"
                />
                <div className="flex-1">
                  <Label htmlFor="auth-oauth2" className="font-semibold text-sm cursor-pointer">Method 1: OAuth 2.0 Credentials</Label>
                  <p className="text-xs text-muted-foreground">Use Client ID & Secret for authentication</p>
                </div>
              </div>

              {settings.ola_maps_auth_method === 'oauth2' && (
                <>
                  <div className="space-y-2 mt-4">
                    <Label htmlFor="client-id">Ola Maps Client ID</Label>
                    <Input
                      id="client-id"
                      type="text"
                      value={settings.ola_maps_client_id}
                      onChange={(e) => handleChange('ola_maps_client_id', e.target.value)}
                      placeholder={settingsMetadata.ola_maps_client_id?.metadata?.placeholder || 'Enter your Client ID'}
                      disabled={testedMethod === 'oauth2'}
                    />
                    <p className="text-sm text-muted-foreground">
                      {settingsMetadata.ola_maps_client_id?.description}
                    </p>
                  </div>

                  <div className="space-y-2">
                    <Label htmlFor="client-secret">Ola Maps Client Secret</Label>
                    <div className="relative">
                      <Input
                        id="client-secret"
                        type={showClientSecret ? 'text' : 'password'}
                        value={settings.ola_maps_client_secret}
                        onChange={(e) => handleChange('ola_maps_client_secret', e.target.value)}
                        placeholder={settingsMetadata.ola_maps_client_secret?.metadata?.placeholder || 'Enter your Client Secret'}
                        className="pr-10"
                        disabled={testedMethod === 'oauth2'}
                      />
                      <button
                        type="button"
                        onClick={() => setShowClientSecret(!showClientSecret)}
                        className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                        disabled={testedMethod === 'oauth2'}
                      >
                        {showClientSecret ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                      </button>
                    </div>
                    <p className="text-sm text-muted-foreground">
                      {settingsMetadata.ola_maps_client_secret?.description}
                    </p>
                  </div>

                  {settings.ola_maps_enabled && (
                    <Button
                      variant="outline"
                      size="sm"
                      onClick={handleTestOAuth2}
                      disabled={testing || !settings.ola_maps_client_id || !settings.ola_maps_client_secret || testedMethod === 'oauth2'}
                      className="mt-3"
                    >
                      {testing ? (
                        <>
                          <Loader2 className="h-4 w-4 mr-2 animate-spin" />
                          Testing...
                        </>
                      ) : (
                        <>
                          <Info className="h-4 w-4 mr-2" />
                          Test OAuth 2.0
                        </>
                      )}
                    </Button>
                  )}

                  {testResult.status && settings.ola_maps_auth_method === 'oauth2' && (
                    <div className={`flex items-start gap-2 p-4 rounded-lg border mt-3 ${
                      testResult.status === 'success'
                        ? 'bg-green-50 border-green-200 text-green-800'
                        : 'bg-red-50 border-red-200 text-red-800'
                    }`}>
                      {testResult.status === 'success' ? (
                        <CheckCircle className="h-5 w-5 mt-0.5" />
                      ) : (
                        <AlertCircle className="h-5 w-5 mt-0.5" />
                      )}
                      <p className="text-sm">{testResult.message}</p>
                    </div>
                  )}
                </>
              )}
            </div>

            <div className="border-t" />

            {/* API Key Method */}
            <div className="space-y-3 p-4 border rounded-lg" style={{ backgroundColor: settings.ola_maps_auth_method === 'api_key' ? '#f0f9ff' : '#f9fafb' }}>
              <div className="flex items-center space-x-3">
                <input
                  type="radio"
                  id="auth-api-key"
                  name="auth-method"
                  value="api_key"
                  checked={settings.ola_maps_auth_method === 'api_key'}
                  onChange={(e) => handleChange('ola_maps_auth_method', e.target.value as 'api_key' | 'oauth2')}
                  disabled={testedMethod !== null && testedMethod !== 'api_key'}
                  className="h-5 w-5"
                />
                <div className="flex-1">
                  <Label htmlFor="auth-api-key" className="font-semibold text-sm cursor-pointer">Method 2: API Key</Label>
                  <p className="text-xs text-muted-foreground">Use simple API Key for authentication</p>
                </div>
              </div>

              {settings.ola_maps_auth_method === 'api_key' && (
                <>
                  <div className="space-y-2 mt-4">
                    <Label htmlFor="api-key">Ola Maps API Key</Label>
                    <div className="relative">
                      <Input
                        id="api-key"
                        type={showApiKey ? 'text' : 'password'}
                        value={settings.ola_maps_api_key}
                        onChange={(e) => handleChange('ola_maps_api_key', e.target.value)}
                        placeholder={settingsMetadata.ola_maps_api_key?.metadata?.placeholder || 'Enter your API key'}
                        className="pr-10"
                        disabled={testedMethod === 'api_key'}
                      />
                      <button
                        type="button"
                        onClick={() => setShowApiKey(!showApiKey)}
                        className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                        disabled={testedMethod === 'api_key'}
                      >
                        {showApiKey ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                      </button>
                    </div>
                    <p className="text-sm text-muted-foreground">
                      {settingsMetadata.ola_maps_api_key?.description}
                    </p>
                  </div>

                  {settings.ola_maps_enabled && (
                    <Button
                      variant="outline"
                      size="sm"
                      onClick={handleTestApiKey}
                      disabled={testing || !settings.ola_maps_api_key || testedMethod === 'api_key'}
                      className="mt-3"
                    >
                      {testing ? (
                        <>
                          <Loader2 className="h-4 w-4 mr-2 animate-spin" />
                          Testing...
                        </>
                      ) : (
                        <>
                          <Info className="h-4 w-4 mr-2" />
                          Test API Key
                        </>
                      )}
                    </Button>
                  )}

                  {testResult.status && settings.ola_maps_auth_method === 'api_key' && (
                    <div className={`flex items-start gap-2 p-4 rounded-lg border mt-3 ${
                      testResult.status === 'success'
                        ? 'bg-green-50 border-green-200 text-green-800'
                        : 'bg-red-50 border-red-200 text-red-800'
                    }`}>
                      {testResult.status === 'success' ? (
                        <CheckCircle className="h-5 w-5 mt-0.5" />
                      ) : (
                        <AlertCircle className="h-5 w-5 mt-0.5" />
                      )}
                      <p className="text-sm">{testResult.message}</p>
                    </div>
                  )}
                </>
              )}
            </div>
          </div>

          <div className="border-t pt-6" />

          <div className="space-y-2">
            <Label htmlFor="cache-duration">Cache Duration (minutes)</Label>
            <Input
              id="cache-duration"
              type="number"
              value={settings.ola_maps_cache_minutes}
              onChange={(e) =>
                handleChange('ola_maps_cache_minutes', parseInt(e.target.value) || 0)
              }
              disabled={!settings.ola_maps_enabled}
              min={settingsMetadata.ola_maps_cache_minutes?.metadata?.min || 0}
              max={settingsMetadata.ola_maps_cache_minutes?.metadata?.max || 1440}
            />
            <p className="text-sm text-muted-foreground">
              {settingsMetadata.ola_maps_cache_minutes?.metadata?.hint}
            </p>
          </div>

          <div className="flex gap-3 pt-4">
            <Button
              onClick={handleSave}
              disabled={!hasChanges || saving}
            >
              {saving ? (
                <>
                  <Loader2 className="h-4 w-4 mr-2 animate-spin" />
                  Saving...
                </>
              ) : (
                <>
                  <Save className="h-4 w-4 mr-2" />
                  Save Changes
                </>
              )}
            </Button>

            <Button
              variant="outline"
              onClick={handleReset}
              disabled={!hasChanges || saving}
            >
              Reset
            </Button>
          </div>

          {hasChanges && (
            <div className="flex items-start gap-2 p-4 rounded-lg border bg-yellow-50 border-yellow-200 text-yellow-800">
              <AlertCircle className="h-5 w-5 mt-0.5" />
              <p className="text-sm">You have unsaved changes. Click "Save Changes" to apply them.</p>
            </div>
          )}
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>Important Notes</CardTitle>
        </CardHeader>
        <CardContent>
          <ul className="list-disc list-inside space-y-2 text-sm text-muted-foreground">
            <li>API keys are encrypted and securely stored in the database</li>
            <li>Changes to settings will affect all route optimization and geocoding operations</li>
            <li>Higher cache duration reduces API calls but may show slightly outdated data</li>
            <li>Test the API connection after updating the API key to ensure it is valid</li>
            <li>The integration must be enabled for route optimization features to work</li>
          </ul>
        </CardContent>
      </Card>
    </div>
  );
};

export default OlaMapsSettingsPage;
