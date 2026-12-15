import 'package:flutter_test/flutter_test.dart';
import 'package:hadir_mobile/main.dart';

void main() {
  testWidgets('halaman setup menampilkan identitas Hadir', (WidgetTester tester) async {
    await tester.pumpWidget(const HadirApp(initialUrl: null));
    expect(find.text('Hadir Absensi'), findsOneWidget);
    expect(find.text('Buka Aplikasi'), findsOneWidget);
  });
}
