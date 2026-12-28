import java.util.ArrayList;
import java.util.List;

// Запуск клиента. Классы: Lms.java, CoreLms.java, OpenEdxLms.java, LmsException.java
// Сборка: javac *.java
// Запуск: java Main http://localhost:8080 ТОКЕН http://адрес-open-edx
public class Main {
    public static void main(String[] args) {
        if (args.length != 3) {
            System.out.println("Usage: java Main PLATFORM_URL TOKEN OPENEDX_URL");
            return;
        }
        List<Lms> platforms = new ArrayList<>();
        platforms.add(new CoreLms(args[0], args[1]));
        platforms.add(new OpenEdxLms(args[2]));

        for (Lms lms : platforms) {
            try {
                List<String> courses = lms.getCourses();
                System.out.println(lms.getName() + ": OK, courses " + courses.size());
                for (String title : courses) System.out.println("  - " + title);
            } catch (LmsException e) {
                System.out.println(lms.getName() + ": FAILED, " + e.getMessage());
            }
        }
    }
}
