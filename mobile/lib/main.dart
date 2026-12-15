import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:image_picker/image_picker.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:webview_flutter/webview_flutter.dart';
import 'package:webview_flutter_android/webview_flutter_android.dart';

const String kDefaultUrl = 'https://localdan.web.id/mitramasmotor/absensi/login';
const String _urlKey = 'hadir_server_url';
const String _urlVersionKey = 'hadir_url_version';
const String _urlVersion = 'mitramasmotor-https-2026-11-30';
const Color kGreen = Color(0xFF123E38);
const Color kGreenSoft = Color(0xFF2F6B4F);
const Color kPaper = Color(0xFFF6F4EE);

final GlobalKey<NavigatorState> appNavigatorKey = GlobalKey<NavigatorState>();

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  final prefs = await SharedPreferences.getInstance();
  final saved = prefs.getString(_urlKey);
  final savedVersion = prefs.getString(_urlVersionKey);
  final initialUrl = (savedVersion == _urlVersion && saved != null && saved.isNotEmpty)
      ? saved
      : kDefaultUrl;
  await prefs.setString(_urlKey, initialUrl);
  await prefs.setString(_urlVersionKey, _urlVersion);
  runApp(HadirApp(initialUrl: initialUrl));
}

class HadirApp extends StatelessWidget {
  const HadirApp({super.key, this.initialUrl});

  final String? initialUrl;

  @override
  Widget build(BuildContext context) {
    final theme = ThemeData(
      useMaterial3: true,
      colorScheme: ColorScheme.fromSeed(
        seedColor: kGreen,
        primary: kGreen,
        secondary: kGreenSoft,
        surface: kPaper,
      ),
      scaffoldBackgroundColor: kPaper,
      appBarTheme: const AppBarTheme(
        backgroundColor: kGreen,
        foregroundColor: Colors.white,
        elevation: 0,
        centerTitle: false,
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: Colors.white,
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: BorderSide(color: Colors.black.withValues(alpha: .12)),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: BorderSide(color: Colors.black.withValues(alpha: .12)),
        ),
      ),
    );
    return MaterialApp(
      title: 'Hadir Absensi',
      debugShowCheckedModeBanner: false,
      navigatorKey: appNavigatorKey,
      theme: theme,
      home: initialUrl == null || initialUrl!.trim().isEmpty
          ? const SetupPage()
          : WebPage(initialUrl: initialUrl!),
    );
  }
}

class LogoA extends StatelessWidget {
  const LogoA({super.key, this.size = 44});

  final double size;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: kGreen,
        shape: BoxShape.circle,
        border: Border.all(color: const Color(0xFF9BC3B4), width: size > 60 ? 2 : 1),
        boxShadow: size > 60
            ? [
                BoxShadow(
                  color: kGreen.withValues(alpha: .25),
                  blurRadius: 18,
                  offset: const Offset(0, 8),
                ),
              ]
            : null,
      ),
      child: Text(
        'A',
        style: TextStyle(
          color: Colors.white,
          fontSize: size * .52,
          fontWeight: FontWeight.w800,
          height: 1,
          letterSpacing: -.5,
        ),
      ),
    );
  }
}

class SetupPage extends StatefulWidget {
  const SetupPage({super.key, this.initialUrl});

  final String? initialUrl;

  @override
  State<SetupPage> createState() => _SetupPageState();
}

class _SetupPageState extends State<SetupPage> {
  late final TextEditingController _urlController;
  String? _error;

  @override
  void initState() {
    super.initState();
    _urlController = TextEditingController(
      text: (widget.initialUrl == null || widget.initialUrl!.trim().isEmpty)
          ? kDefaultUrl
          : widget.initialUrl,
    );
  }

  @override
  void dispose() {
    _urlController.dispose();
    super.dispose();
  }

  String? _normalizeUrl(String raw) {
    var value = raw.trim();
    if (value.isEmpty) return null;
    if (!value.contains('://')) value = 'http://$value';
    final uri = Uri.tryParse(value);
    if (uri == null || !uri.hasAuthority) return null;
    if (uri.scheme != 'http' && uri.scheme != 'https') return null;
    return uri.toString();
  }

  Future<void> _open() async {
    final url = _normalizeUrl(_urlController.text);
    if (url == null) {
      setState(() => _error = 'Alamat server tidak valid. Contoh: http://192.168.8.14/absensi/');
      return;
    }
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_urlKey, url);
    if (!mounted) return;
    Navigator.of(context).pushAndRemoveUntil(
      MaterialPageRoute(builder: (_) => WebPage(initialUrl: url)),
      (route) => false,
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 460),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Center(child: LogoA(size: 96)),
                  const SizedBox(height: 22),
                  const Text(
                    'Hadir Absensi',
                    textAlign: TextAlign.center,
                    style: TextStyle(
                      fontSize: 28,
                      fontWeight: FontWeight.w800,
                      color: kGreen,
                      letterSpacing: -.5,
                    ),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    'Aplikasi absensi Mitra Mas Motor. Masukkan alamat server web yang sama dengan yang dibuka di browser.',
                    textAlign: TextAlign.center,
                    style: TextStyle(color: Colors.black.withValues(alpha: .62), height: 1.45),
                  ),
                  const SizedBox(height: 28),
                  TextField(
                    controller: _urlController,
                    keyboardType: TextInputType.url,
                    autocorrect: false,
                    textInputAction: TextInputAction.go,
                    onSubmitted: (_) => _open(),
                    decoration: InputDecoration(
                      labelText: 'Alamat server',
                      hintText: kDefaultUrl,
                      prefixIcon: const Icon(Icons.language_outlined),
                      errorText: _error,
                    ),
                  ),
                  const SizedBox(height: 10),
                  Text(
                    'Dari HP, gunakan IP laptop (bukan localhost). Laptop dan HP harus berada di Wi-Fi yang sama.',
                    style: TextStyle(fontSize: 12.5, color: Colors.black.withValues(alpha: .55), height: 1.4),
                  ),
                  const SizedBox(height: 22),
                  FilledButton.icon(
                    onPressed: _open,
                    icon: const Icon(Icons.login),
                    label: const Padding(
                      padding: EdgeInsets.symmetric(vertical: 12),
                      child: Text('Buka Aplikasi', style: TextStyle(fontWeight: FontWeight.w700)),
                    ),
                  ),
                  const SizedBox(height: 18),
                  Text(
                    'WebView Android • Hadir v1.0',
                    textAlign: TextAlign.center,
                    style: TextStyle(fontSize: 12, color: Colors.black.withValues(alpha: .38)),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class WebPage extends StatefulWidget {
  const WebPage({super.key, required this.initialUrl});

  final String initialUrl;

  @override
  State<WebPage> createState() => _WebPageState();
}

class _WebPageState extends State<WebPage> {
  late final WebViewController _controller;
  double _progress = 0;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _controller = WebViewController();
    _configure();
  }

  Future<void> _configure() async {
    await _controller.setJavaScriptMode(JavaScriptMode.unrestricted);
    await _controller.setUserAgent(
      'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 '
      '(KHTML, like Gecko) Chrome/120.0.0.0 Mobile Safari/537.36',
    );
    await _controller.setBackgroundColor(kPaper);
    await _controller.setNavigationDelegate(
      NavigationDelegate(
        onProgress: (progress) {
          if (!mounted) return;
          setState(() => _progress = progress / 100);
        },
        onPageStarted: (_) {
          if (!mounted) return;
          setState(() {
            _loading = true;
            _error = null;
          });
        },
        onPageFinished: (_) {
          if (!mounted) return;
          setState(() => _loading = false);
        },
        onWebResourceError: (error) {
          if (!mounted) return;
          if (error.isForMainFrame ?? true) {
            setState(() {
              _loading = false;
              _error = error.description;
            });
          }
        },
        onNavigationRequest: (request) {
          final uri = Uri.tryParse(request.url);
          if (uri == null) return NavigationDecision.prevent;
          if (uri.scheme == 'http' || uri.scheme == 'https') {
            return NavigationDecision.navigate;
          }
          return NavigationDecision.prevent;
        },
      ),
    );

    final platform = _controller.platform;
    if (platform is AndroidWebViewController) {
      await platform.setMediaPlaybackRequiresUserGesture(false);
      await platform.setGeolocationPermissionsPromptCallbacks(
        onShowPrompt: (request) async =>
            const GeolocationPermissionsResponse(allow: true, retain: false),
      );
      await platform.setOnPlatformPermissionRequest((request) {
        request.grant();
      });
      await platform.setOnShowFileSelector((params) => _pickFiles());
    }

    await _controller.loadRequest(Uri.parse(widget.initialUrl));
  }

  Future<List<String>> _pickFiles() async {
    if (!mounted) return const <String>[];
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(22)),
      ),
      builder: (ctx) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const SizedBox(height: 8),
            Container(
              width: 42,
              height: 4,
              decoration: BoxDecoration(
                color: Colors.black.withValues(alpha: .15),
                borderRadius: BorderRadius.circular(4),
              ),
            ),
            const SizedBox(height: 8),
            ListTile(
              leading: const Icon(Icons.photo_camera_outlined),
              title: const Text('Ambil dari kamera'),
              onTap: () => Navigator.pop(ctx, ImageSource.camera),
            ),
            ListTile(
              leading: const Icon(Icons.photo_library_outlined),
              title: const Text('Pilih dari galeri'),
              onTap: () => Navigator.pop(ctx, ImageSource.gallery),
            ),
            const SizedBox(height: 6),
          ],
        ),
      ),
    );
    if (source == null) return const <String>[];
    try {
      final picked = await ImagePicker().pickImage(
        source: source,
        imageQuality: 88,
        maxWidth: 2400,
      );
      if (picked == null) return const <String>[];
      return <String>[picked.path];
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Gagal mengambil gambar: $error')),
        );
      }
      return const <String>[];
    }
  }

  Future<void> _openInBrowser() async {
    final uri = Uri.tryParse(widget.initialUrl);
    if (uri == null) return;
    final opened = await launchUrl(uri, mode: LaunchMode.externalApplication);
    if (!opened && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Browser tidak dapat dibuka.')),
      );
    }
  }

  Future<void> _openSettings() async {
    final currentUrl = await _controller.currentUrl();
    if (!mounted) return;
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => SetupPage(initialUrl: currentUrl ?? widget.initialUrl),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, result) async {
        if (didPop) return;
        if (await _controller.canGoBack()) {
          await _controller.goBack();
        } else {
          await SystemNavigator.pop();
        }
      },
      child: Scaffold(
        appBar: AppBar(
          titleSpacing: 16,
          title: Row(
            children: [
              const LogoA(size: 30),
              const SizedBox(width: 10),
              const Text(
                'Hadir Absensi',
                style: TextStyle(fontSize: 17, fontWeight: FontWeight.w700),
              ),
            ],
          ),
          actions: [
            IconButton(
              tooltip: 'Muat ulang',
              onPressed: () => _controller.reload(),
              icon: const Icon(Icons.refresh),
            ),
            IconButton(
              tooltip: 'Buka di browser',
              onPressed: _openInBrowser,
              icon: const Icon(Icons.open_in_browser),
            ),
            IconButton(
              tooltip: 'Pengaturan server',
              onPressed: _openSettings,
              icon: const Icon(Icons.settings_outlined),
            ),
          ],
        ),
        body: Column(
          children: [
            if (_loading)
              LinearProgressIndicator(
                value: _progress > 0 && _progress < 1 ? _progress : null,
                minHeight: 2.5,
                backgroundColor: kPaper,
                color: kGreenSoft,
              ),
            Expanded(
              child: _error == null
                  ? WebViewWidget(controller: _controller)
                  : _ErrorView(
                      message: _error!,
                      onRetry: () {
                        setState(() {
                          _error = null;
                          _loading = true;
                        });
                        _controller.reload();
                      },
                      onSettings: _openSettings,
                    ),
            ),
          ],
        ),
      ),
    );
  }
}

class _ErrorView extends StatelessWidget {
  const _ErrorView({
    required this.message,
    required this.onRetry,
    required this.onSettings,
  });

  final String message;
  final VoidCallback onRetry;
  final VoidCallback onSettings;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: ConstrainedBox(
          constraints: const BoxConstraints(maxWidth: 420),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const LogoA(size: 72),
              const SizedBox(height: 18),
              const Text(
                'Server tidak dapat dibuka',
                style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: kGreen),
              ),
              const SizedBox(height: 8),
              Text(
                message,
                textAlign: TextAlign.center,
                style: TextStyle(color: Colors.black.withValues(alpha: .6), height: 1.4),
              ),
              const SizedBox(height: 18),
              FilledButton.icon(
                onPressed: onRetry,
                icon: const Icon(Icons.refresh),
                label: const Text('Coba lagi'),
              ),
              TextButton.icon(
                onPressed: onSettings,
                icon: const Icon(Icons.settings_outlined),
                label: const Text('Ubah alamat server'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
